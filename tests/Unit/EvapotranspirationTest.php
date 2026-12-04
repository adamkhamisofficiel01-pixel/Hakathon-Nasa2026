<?php

namespace Tests\Unit;

use App\Services\Evapotranspiration as E;
use PHPUnit\Framework\TestCase;

/** FAO-56 reference evapotranspiration, effective rain, Kc curve and irrigation need. */
class EvapotranspirationTest extends TestCase
{
    /**
     * FAO-56 Example 17 (Bangkok, April, monthly data): 13°44'N, 2 m, Tmax 34.8, Tmin 25.6 °C, ea 2.85 kPa,
     * u2 2 m/s, n 8.5 h, T(March) 29.2 °C → Ra 38.06, Rs 22.65 MJ m-2 day-1, ET0 = 5.72 mm/day.
     * https://www.fao.org/4/x0490e/x0490e08.htm
     */
    public function test_penman_monteith_matches_fao56_example_17(): void
    {
        $lat = 13 + 44 / 60;
        $ra = E::ra($lat, 105);
        $this->assertEqualsWithDelta(38.06, $ra, 0.05);

        $rs = (0.25 + 0.50 * 8.5 / 12.31) * $ra; // Angström, as in the example
        $this->assertEqualsWithDelta(22.65, $rs, 0.05);

        $g = 0.14 * (30.2 - 29.2);
        $this->assertEqualsWithDelta(5.72, E::penmanMonteithEa(34.8, 25.6, 2.85, $rs, 2.0, $lat, 2, 105, $g), 0.03);

        // Same result through the relative-humidity form (ea = RH/100 × es) used with NASA POWER RH2M.
        $rh = 100 * 2.85 / ((E::svp(34.8) + E::svp(25.6)) / 2);
        $this->assertEqualsWithDelta(5.72, E::penmanMonteith(34.8, 25.6, $rh, $rs, 2.0, $lat, 2, 4, 29.2), 0.05);
    }

    /** FAO-56 Eq. 52 with the Example 17 temperatures: 0.0023 (T + 17.8) √(Tmax − Tmin) × 0.408 Ra. */
    public function test_hargreaves_fallback(): void
    {
        $lat = 13 + 44 / 60;
        $expected = 0.0023 * (30.2 + 17.8) * sqrt(34.8 - 25.6) * 0.408 * 38.06;

        $this->assertEqualsWithDelta($expected, E::hargreaves(34.8, 25.6, $lat, 105), 0.02);
        $this->assertEqualsWithDelta(5.20, E::hargreaves(34.8, 25.6, $lat, 105), 0.02);
    }

    public function test_effective_rain_uses_the_usda_scs_formula(): void
    {
        $this->assertSame(0.0, E::effectiveRain(0));
        $this->assertEqualsWithDelta(84.0, E::effectiveRain(100), 1e-9);   // 100 (125 − 20) / 125
        $this->assertEqualsWithDelta(155.0, E::effectiveRain(300), 1e-9);  // 125 + 0.1 × 300
    }

    public function test_kc_curve_runs_from_kc_ini_to_kc_end(): void
    {
        $kc = ['ini' => 0.7, 'mid' => 1.15, 'end' => 0.25];
        $stages = ['initial' => 0.15, 'development' => 0.25, 'mid' => 0.40, 'late' => 0.20];

        $this->assertSame(0.7, E::kc($kc, 0, 7, $stages));            // sowing month
        $this->assertSame(1.15, E::kc($kc, 3, 7, $stages));           // middle of the season
        $this->assertEqualsWithDelta(0.25, E::kc($kc, 6, 7, $stages), 1e-9); // harvest month
    }

    public function test_irrigation_need_and_cubic_metres(): void
    {
        // Month 1: 100 mm ET0, Kc 1, 50 mm rain (46 mm effective) → 54 mm. Month 2: 150 mm, no rain → 150 mm.
        $need = E::irrigationNeed([100.0, 150.0], [50.0, 0.0], [1.0, 1.0]);
        $this->assertEqualsWithDelta(204.0, $need, 1e-9);

        // Rain above the crop's demand never gives a negative need.
        $this->assertSame(0.0, E::irrigationNeed([50.0], [200.0], [1.0]));

        // 1 mm on 1 ha = 10 m³.
        $this->assertSame(10200.0, E::cubicMetres(204, 5));
    }
}
