<?php

namespace App\Services;

/**
 * Trend statistics on an annual series (pure PHP, no packages, no I/O).
 *
 * - Sen's slope: median of all pairwise slopes. Robust to outliers, standard for climate trends.
 * - Mann–Kendall: non-parametric test of a monotonic trend (tie-corrected variance, continuity-corrected Z).
 * - Anomalies against the WMO 1991–2020 normal.
 *
 * Series are passed as [year => value], with numeric years.
 */
class TrendAnalyzer
{
    public const BASELINE_FROM = 1991;
    public const BASELINE_TO = 2020;

    /**
     * Full analysis of one series.
     *
     * @param  array<int, float>  $series  [year => value]
     */
    public function analyze(array $series): array
    {
        ksort($series);
        $years = array_keys($series);
        $values = array_values($series);

        $slope = $this->senSlope($years, $values);
        $mk = $this->mannKendall($values);
        $baseline = $this->baselineMean($series);

        return [
            'slope_per_year'   => $slope,
            'slope_per_decade' => $slope === null ? null : $slope * 10,
            'pct_per_decade'   => ($slope === null || ! $baseline) ? null : $slope * 10 / $baseline * 100,
            'intercept'        => $slope === null ? null : $this->senIntercept($years, $values, $slope),
            'baseline_mean'    => $baseline,
            'anomalies'        => $this->anomalies($series, $baseline),
            'mk_s'             => $mk['s'],
            'mk_var'           => $mk['var'],
            'mk_z'             => $mk['z'],
            'p_value'          => $mk['p'],
            'confidence'       => $this->confidence($mk['p']),
            'n'                => count($values),
        ];
    }

    /** Sen's slope: median of (yj − yi) / (xj − xi) for every pair i < j. Units: value per x unit. */
    public function senSlope(array $xs, array $ys): ?float
    {
        $slopes = [];
        $n = count($ys);
        for ($i = 0; $i < $n - 1; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if ($xs[$j] != $xs[$i]) {
                    $slopes[] = ($ys[$j] - $ys[$i]) / ($xs[$j] - $xs[$i]);
                }
            }
        }

        return $slopes ? $this->median($slopes) : null;
    }

    /** Intercept of the Sen line (Conover): median of (y − slope·x). Used to draw the trend line. */
    public function senIntercept(array $xs, array $ys, float $slope): float
    {
        return $this->median(array_map(fn ($x, $y) => $y - $slope * $x, $xs, $ys));
    }

    /**
     * Mann–Kendall test.
     * S = Σ sign(xj − xi); Var(S) = [n(n−1)(2n+5) − Σ t(t−1)(2t+5)] / 18 (t = size of each tie group);
     * Z = (S − 1)/√Var if S > 0, (S + 1)/√Var if S < 0, else 0; p = 2·(1 − Φ(|Z|)).
     *
     * @return array{s:int, var:float, z:float, p:float|null}
     */
    public function mannKendall(array $values): array
    {
        $values = array_values($values);
        $n = count($values);
        if ($n < 3) {
            return ['s' => 0, 'var' => 0.0, 'z' => 0.0, 'p' => null];
        }

        $s = 0;
        for ($i = 0; $i < $n - 1; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $s += $values[$j] <=> $values[$i];
            }
        }

        // Tie correction: group equal values (string keys avoid float-key truncation).
        $ties = 0;
        foreach (array_count_values(array_map(fn ($v) => (string) $v, $values)) as $t) {
            if ($t > 1) {
                $ties += $t * ($t - 1) * (2 * $t + 5);
            }
        }
        $var = ($n * ($n - 1) * (2 * $n + 5) - $ties) / 18;

        if ($var <= 0) {
            return ['s' => $s, 'var' => (float) $var, 'z' => 0.0, 'p' => 1.0];
        }

        $z = match (true) {
            $s > 0 => ($s - 1) / sqrt($var),
            $s < 0 => ($s + 1) / sqrt($var),
            default => 0.0,
        };

        $p = 2 * (1 - $this->normalCdf(abs($z)));

        return ['s' => $s, 'var' => (float) $var, 'z' => $z, 'p' => max(0.0, min(1.0, $p))];
    }

    /** 'strong' (p < 0.01), 'evidence' (p < 0.05) or 'none'. */
    public function confidence(?float $p): string
    {
        return match (true) {
            $p === null => 'none',
            $p < 0.01 => 'strong',
            $p < 0.05 => 'evidence',
            default => 'none',
        };
    }

    /** Mean over the WMO 1991–2020 normal; null if fewer than 25 of the 30 years are present. */
    public function baselineMean(array $series): ?float
    {
        $in = array_filter($series, fn ($y) => $y >= self::BASELINE_FROM && $y <= self::BASELINE_TO, ARRAY_FILTER_USE_KEY);

        return count($in) >= 25 ? array_sum($in) / count($in) : null;
    }

    /** @return array<int, float> [year => value − baseline] */
    public function anomalies(array $series, ?float $baseline): array
    {
        if ($baseline === null) {
            return [];
        }

        return array_map(fn ($v) => $v - $baseline, $series);
    }

    /** Standard normal CDF: Φ(z) = ½·(1 + erf(z/√2)). */
    public function normalCdf(float $z): float
    {
        return 0.5 * (1 + $this->erf($z / M_SQRT2));
    }

    /** erf approximation, Abramowitz & Stegun 7.1.26 (max error 1.5e-7). */
    public function erf(float $x): float
    {
        $sign = $x < 0 ? -1 : 1;
        $x = abs($x);
        $t = 1 / (1 + 0.3275911 * $x);
        $y = 1 - ((((1.061405429 * $t - 1.453152027) * $t + 1.421413741) * $t - 0.284496736) * $t + 0.254829592) * $t * exp(-$x * $x);

        return $sign * $y;
    }

    private function median(array $values): float
    {
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return $n % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }
}
