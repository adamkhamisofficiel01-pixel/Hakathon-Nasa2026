<?php

namespace Tests\Unit;

use App\Services\FieldLocator;
use App\Services\LandCheckService;
use App\Services\TerrainService;
use Tests\TestCase;

/** Slope from a 3×3 SRTM grid, the Williams (1995) K factor and the erosion-potential indicator. */
class TerrainErosionTest extends TestCase
{
    private function svc(): LandCheckService
    {
        return new LandCheckService(config('land_check'), config('crops'));
    }

    public function test_slope_from_a_3x3_elevation_grid(): void
    {
        // A plane rising 3 m every 30 m eastwards = 10 % slope; the same plane northwards too.
        $east = [[0, 3, 6], [0, 3, 6], [0, 3, 6]];
        $this->assertEqualsWithDelta(10.0, TerrainService::slopeFromGrid($east, 30, 30), 1e-9);
        $north = [[6, 6, 6], [3, 3, 3], [0, 0, 0]];
        $this->assertEqualsWithDelta(10.0, TerrainService::slopeFromGrid($north, 30, 30), 1e-9);
        // Both at once: √(10² + 10²).
        $diag = [[3, 6, 9], [0, 3, 6], [-3, 0, 3]];
        $this->assertEqualsWithDelta(sqrt(200), TerrainService::slopeFromGrid($diag, 30, 30), 1e-9);

        $this->assertSame(0.0, TerrainService::slopeFromGrid(array_fill(0, 3, [500, 500, 500]), 30, 30));
        $this->assertNull(TerrainService::slopeFromGrid([[1, 2, 3], [1, null, 3], [1, 2, 3]], 30, 30)); // SRTM void

        // Saved real answer (Meknès sample point, 2026-11-14): Horn slope = 10.9 %.
        $z = array_column(json_decode(file_get_contents(base_path('tests/Fixtures/opentopodata_meknes_3x3.json')), true)['results'], 'elevation');
        $this->assertEqualsWithDelta(10.9, TerrainService::slopeFromGrid(array_chunk($z, 3), 30, 30), 0.05);
    }

    public function test_the_grid_is_3x3_points_30_m_apart_around_the_sample_point(): void
    {
        $g = TerrainService::grid(33.9435, -5.5473);

        $this->assertCount(9, $g['points']);
        $this->assertSame([33.9435, -5.5473], $g['points'][4]);                    // centre
        $this->assertGreaterThan($g['points'][4][0], $g['points'][1][0]);          // first row is north
        foreach ([1, 3, 5, 7] as $i) {
            $km = FieldLocator::distanceKm(33.9435, -5.5473, $g['points'][$i][0], $g['points'][$i][1]);
            $this->assertEqualsWithDelta(0.030, $km, 0.001);
        }
    }

    /**
     * Williams (1995) EPIC K factor, worked by hand for sand 40 %, silt 40 %, clay 20 %, organic carbon 1 %:
     * fcsand = 0.2 + 0.3·e^(−0.0256·40·0.6) = 0.3623; fcl-si = (40/60)^0.3 = 0.8855;
     * forgc = 1 − 0.25/(1 + e^0.77) = 0.9209; fhisand = 1 − 0.42/(0.6 + e^8.23) = 0.9999;
     * K = 0.1317 × 0.2954 = 0.0389 t·ha·h/(ha·MJ·mm).
     */
    public function test_k_factor_follows_the_williams_1995_equation(): void
    {
        $this->assertEqualsWithDelta(0.0389, LandCheckService::kFactor(40, 40, 20, 1.0), 0.0001);

        // More organic carbon, more sand or a higher clay share lower erodibility; silty soils are the most erodible.
        $base = LandCheckService::kFactor(40, 40, 20, 1.0);
        $this->assertLessThan($base, LandCheckService::kFactor(40, 40, 20, 3.0));
        $this->assertLessThan($base, LandCheckService::kFactor(90, 5, 5, 1.0));
        $this->assertLessThan($base, LandCheckService::kFactor(20, 30, 50, 1.0));
        $this->assertGreaterThan($base, LandCheckService::kFactor(10, 75, 15, 1.0));
    }

    public function test_erosion_potential_combines_k_slope_and_heavy_rain(): void
    {
        $s = $this->svc();

        $flat = $s->erosion(0.015, ['slope_pct' => 1.0], 'low');
        $this->assertSame('low', $flat['level']);           // 0 + 0 + 0
        $this->assertSame('low', $flat['k_class']);

        $mid = $s->erosion(0.03, ['slope_pct' => 4.0], 'moderate');
        $this->assertSame(3, $mid['points']);               // 1 + 1 + 1
        $this->assertSame('moderate', $mid['level']);

        $steep = $s->erosion(0.045, ['slope_pct' => 15.0], 'high');
        $this->assertSame(7, $steep['points']);             // 2 + 3 + 2
        $this->assertSame('high', $steep['level']);

        // Heavy rain unknown counts as moderate; no slope or no K → not assessed.
        $this->assertSame(1, $s->erosion(0.015, ['slope_pct' => 1.0], null)['points']);
        $this->assertNull($s->erosion(null, ['slope_pct' => 3.0], 'low'));
        $this->assertNull($s->erosion(0.03, null, 'low'));
    }

    public function test_slope_class_ladder(): void
    {
        $this->assertSame(['S1', 'S2', 'S3', 'N'], array_map(fn ($v) => $this->svc()->ladder($v, 'slope', false), [3, 8, 15, 25]));
    }
}
