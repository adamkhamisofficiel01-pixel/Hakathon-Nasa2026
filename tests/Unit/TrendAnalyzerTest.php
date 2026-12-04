<?php

namespace Tests\Unit;

use App\Services\TrendAnalyzer;
use PHPUnit\Framework\TestCase;

/**
 * The statistics are the credibility of the project, so each piece is checked against known values.
 * Reference p-values were computed independently in Python with the exact normal CDF (math.erfc);
 * S and Var(S) of the worked example are derived by hand in the comments.
 */
class TrendAnalyzerTest extends TestCase
{
    private TrendAnalyzer $a;

    protected function setUp(): void
    {
        $this->a = new TrendAnalyzer;
    }

    public function test_known_linear_slope_is_recovered_exactly(): void
    {
        // y = 2x + 1 for x = 1..20: every pairwise slope is 2, so Sen's slope = 2 and intercept = 1.
        $xs = range(1, 20);
        $ys = array_map(fn ($x) => 2 * $x + 1, $xs);

        $this->assertSame(2.0, (float) $this->a->senSlope($xs, $ys));
        $this->assertEqualsWithDelta(1.0, $this->a->senIntercept($xs, $ys, 2.0), 1e-12);

        $mk = $this->a->mannKendall($ys);
        $this->assertSame(190, $mk['s']);                       // n(n−1)/2 = 20·19/2, every pair increases
        $this->assertEqualsWithDelta(950.0, $mk['var'], 1e-9);  // 20·19·45/18
        $this->assertLessThan(0.01, $mk['p']);
        $this->assertSame('strong', $this->a->confidence($mk['p']));
    }

    public function test_slope_per_decade_uses_years(): void
    {
        // 0.03 °C per year over 1981–2025 → 0.3 °C per decade.
        $series = [];
        foreach (range(1981, 2025) as $y) {
            $series[$y] = 15 + 0.03 * ($y - 1981);
        }
        $r = $this->a->analyze($series);

        $this->assertEqualsWithDelta(0.3, $r['slope_per_decade'], 1e-9);
        $this->assertSame(45, $r['n']);
        $this->assertSame('strong', $r['confidence']);
    }

    public function test_flat_series_has_no_trend(): void
    {
        $series = array_fill_keys(range(1991, 2020), 12.5);
        $r = $this->a->analyze($series);

        $this->assertSame(0.0, (float) $r['slope_per_decade']);
        $this->assertSame(0, $r['mk_s']);
        $this->assertSame(1.0, $r['p_value']);   // all values tied: Var(S) = 0
        $this->assertSame('none', $r['confidence']);
    }

    public function test_ties_reduce_the_variance(): void
    {
        // [1,1,2,2,3,3]: S = 12 (8 pairs 1<2|3 + 4 pairs 2<3, tied pairs count 0).
        // Var = [6·5·17 − 3·(2·1·9)] / 18 = (510 − 54) / 18 = 25.333…
        // Z = (12 − 1)/√25.333 = 2.18548 → p = 0.028854
        $mk = $this->a->mannKendall([1, 1, 2, 2, 3, 3]);

        $this->assertSame(12, $mk['s']);
        $this->assertEqualsWithDelta(25.3333333, $mk['var'], 1e-6);
        $this->assertEqualsWithDelta(2.185478, $mk['z'], 1e-5);
        $this->assertEqualsWithDelta(0.0288538, $mk['p'], 1e-5);
        $this->assertSame('evidence', $this->a->confidence($mk['p']));
    }

    public function test_hand_checked_mann_kendall_example(): void
    {
        // x = [5, 3, 7, 7, 9, 2, 8, 10], n = 8. Signs of (xj − xi) for each i:
        //   i=1 (5): − + + + − + +  → +3     i=5 (9): − − +  → −1
        //   i=2 (3): + + + − + +    → +4     i=6 (2): + +    → +2
        //   i=3 (7): 0 + − + +      → +2     i=7 (8): +      → +1
        //   i=4 (7): + − + +        → +2
        // S = 13. One tie group of size 2 (value 7): 2·1·9 = 18.
        // Var(S) = (8·7·21 − 18)/18 = 1158/18 = 64.333…; Z = 12/√64.333 = 1.4961 → p = 0.13463 (no clear trend).
        $mk = $this->a->mannKendall([5, 3, 7, 7, 9, 2, 8, 10]);

        $this->assertSame(13, $mk['s']);
        $this->assertEqualsWithDelta(64.333333, $mk['var'], 1e-5);
        $this->assertEqualsWithDelta(1.496109, $mk['z'], 1e-5);
        $this->assertEqualsWithDelta(0.134625, $mk['p'], 1e-5);
        $this->assertSame('none', $this->a->confidence($mk['p']));
        // Sen's slope = median of the 28 pairwise slopes (x = 1..8).
        $this->assertEqualsWithDelta(0.6904762, $this->a->senSlope(range(1, 8), [5, 3, 7, 7, 9, 2, 8, 10]), 1e-6);
    }

    public function test_decreasing_series_gives_negative_z(): void
    {
        $mk = $this->a->mannKendall(range(30, 1));

        $this->assertSame(-435, $mk['s']);
        $this->assertLessThan(0, $mk['z']);
        $this->assertLessThan(0.01, $mk['p']);
    }

    public function test_normal_cdf_and_erf_approximation(): void
    {
        $this->assertEqualsWithDelta(0.5, $this->a->normalCdf(0), 1e-7);
        $this->assertEqualsWithDelta(0.9750021, $this->a->normalCdf(1.96), 2e-7);
        $this->assertEqualsWithDelta(0.0249979, $this->a->normalCdf(-1.96), 2e-7);
        $this->assertEqualsWithDelta(-$this->a->erf(0.7), $this->a->erf(-0.7), 1e-12);
    }

    public function test_confidence_thresholds(): void
    {
        $this->assertSame('strong', $this->a->confidence(0.009));
        $this->assertSame('evidence', $this->a->confidence(0.01));
        $this->assertSame('evidence', $this->a->confidence(0.049));
        $this->assertSame('none', $this->a->confidence(0.05));
        $this->assertSame('none', $this->a->confidence(null));
    }

    public function test_anomalies_use_the_1991_2020_baseline(): void
    {
        $series = [];
        foreach (range(1981, 2025) as $y) {
            $series[$y] = $y >= 1991 && $y <= 2020 ? 10.0 : 11.0;
        }
        $r = $this->a->analyze($series);

        $this->assertSame(10.0, $r['baseline_mean']);
        $this->assertSame(1.0, $r['anomalies'][1985]);
        $this->assertSame(0.0, $r['anomalies'][2000]);
        $this->assertSame(1.0, $r['anomalies'][2024]);
    }

    public function test_baseline_needs_at_least_25_years(): void
    {
        $series = array_fill_keys(range(1997, 2025), 10.0); // only 24 years inside 1991–2020
        $this->assertNull($this->a->baselineMean($series));
        $this->assertSame([], $this->a->analyze($series)['anomalies']);
    }

    public function test_percent_per_decade_is_relative_to_the_baseline(): void
    {
        // Rain rising 2 mm/year with a 1991–2020 mean of 400 mm → 20 mm/decade = 5 %/decade.
        $series = [];
        foreach (range(1981, 2025) as $y) {
            $series[$y] = 400 + 2 * ($y - 2005.5);
        }
        $r = $this->a->analyze($series);

        $this->assertEqualsWithDelta(20.0, $r['slope_per_decade'], 1e-9);
        $this->assertEqualsWithDelta(5.0, $r['pct_per_decade'], 1e-9);
    }
}
