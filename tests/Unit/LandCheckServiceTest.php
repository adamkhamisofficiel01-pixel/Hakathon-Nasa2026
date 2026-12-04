<?php

namespace Tests\Unit;

use App\Services\LandCheckService;
use App\Services\RotationPlanner;
use Tests\TestCase;

/** LandCheckService: FAO classes, the worst-factor rule, drought frequency, the confidence badge, config sources. */
class LandCheckServiceTest extends TestCase
{
    private function svc(): LandCheckService
    {
        return new LandCheckService(config('land_check'), config('crops'));
    }

    /** A synthetic season profile shaped like NasaPowerService::seasonProfile(). */
    private function profile(array $rain, float $heatMedian = 6, float $frostMedian = 0): array
    {
        $ind = fn (float $median, array $series = []) => [
            'n' => count($rain), 'from' => array_key_first($rain), 'to' => array_key_last($rain),
            'median' => $median, 'p20' => $median * .7, 'p80' => $median * 1.3, 'bad_year' => $median, 'bad_percentile' => 20,
            'recent_mean' => $median, 'recent_from' => 2017, 'recent_to' => 2026, 'baseline_mean' => $median,
            'slope_per_decade' => 0.0, 'p_value' => 0.5, 'confidence' => 'none', 'series' => $series,
        ];
        $sorted = array_values($rain);
        sort($sorted);

        return [
            'season_rain' => $ind($sorted[intdiv(count($sorted), 2)], $rain),
            'spring_heat_days' => $ind($heatMedian, array_fill_keys(array_keys($rain), $heatMedian)),
            'frost_days' => $ind($frostMedian, array_fill_keys(array_keys($rain), $frostMedian)),
            'season_dry_spell' => null,
            'season_gwetroot' => null,
        ];
    }

    public function test_the_overall_class_is_the_worst_factor_not_an_average(): void
    {
        $s = $this->svc();

        $this->assertSame('S3', $s->worst(['S1', 'S1', 'S1', 'S3', null]));
        $this->assertSame('N', $s->worst(['S2', 'N', 'S1']));
        $this->assertNull($s->worst([null, null]));

        // Ties are broken by the configured factor order (water first).
        $this->assertSame('rain', $s->limiting(['ph' => 'S3', 'rain' => 'S3', 'frost' => 'S1']));
        $this->assertSame('ph', $s->limiting(['ph' => 'S3', 'rain' => 'S2']));
        $this->assertNull($s->limiting(['ph' => 'S1', 'rain' => 'S1'])); // nothing limits below S1
    }

    public function test_ladders_follow_the_config_boundaries(): void
    {
        $s = $this->svc();

        // Rain: share of seasons that met the crop minimum (higher is better): 80 / 60 / 40 %.
        $this->assertSame(['S1', 'S2', 'S3', 'N'], array_map(fn ($v) => $s->ladder($v, 'rain', true), [85, 65, 45, 10]));
        // Full irrigation need (lower is better): 300 / 600 / 900 mm.
        $this->assertSame(['S1', 'S2', 'S3', 'N'], array_map(fn ($v) => $s->ladder($v, 'irrigation', false), [250, 550, 850, 1000]));
    }

    public function test_ph_classes_match_the_planner_filters(): void
    {
        $s = $this->svc();
        $range = ['min' => 5.5, 'max' => 8.5];

        $this->assertSame('S1', $s->phClass(7.0, $range, false));
        $this->assertSame('S2', $s->phClass(8.3, $range, false));  // within 0.3 of the edge
        $this->assertSame('S3', $s->phClass(8.8, $range, false));  // outside, but inside the planner's tolerance
        $this->assertSame('N', $s->phClass(9.2, $range, true));    // excluded by the planner
    }

    public function test_drought_frequency_compares_1991_2020_with_the_last_10_seasons(): void
    {
        $series = [];
        foreach (range(1991, 2026) as $y) {
            $series[$y] = 100.0;
        }
        foreach ([1993, 1999, 2005, 2010, 2015, 2019] as $y) {
            $series[$y] = 50.0;  // 5 dry seasons in 1991–2020 (2019 is also recent)
        }
        foreach ([2022, 2023, 2024] as $y) {
            $series[$y] = 70.0;  // < 75 % of the median (100)
        }

        $d = $this->svc()->droughtFrequency($series);

        $this->assertEquals(100, $d['median_mm']);
        $this->assertEquals(75, $d['threshold_mm']);
        $this->assertSame(20.0, $d['baseline_pct']);       // 6 / 30
        $this->assertSame(40.0, $d['recent_pct']);         // 2019, 2022, 2023, 2024 of 2017–2026
        $this->assertSame([2019, 2022, 2023, 2024], $d['drought_years']);
        $this->assertSame('S3', $d['class']);              // worse of 20 % and 40 % → ≤ 50 %

        $this->assertNull($this->svc()->droughtFrequency(array_slice($series, 0, 5, true)));
    }

    public function test_irrigated_only_crops_are_not_suitable_rainfed(): void
    {
        $f = $this->svc()->classifyCrop('maize', [
            'excluded' => [['code' => 'irrigated_only', 'crop' => 'maize']],
            'water_share' => 10.0, 'irrigation_mm' => null, 'heat_sensitive' => false, 'frost_sensitive' => true,
        ], null, $this->profile(array_fill_keys(range(1991, 2026), 300.0)), null, false);

        $this->assertSame('N', $f['water_mode']);
        $this->assertSame('N', $this->svc()->worst($f));
        $this->assertSame('water_mode', $this->svc()->limiting($f));
    }

    public function test_confidence_badge_lists_one_reason_per_weakness(): void
    {
        $s = $this->svc();
        $base = ['soil' => ['texture' => 'loam'], 'profile' => ['season_rain' => ['n' => 45]],
            'location' => ['is_preset' => true, 'distance_km' => null]];

        $c = $s->confidence($base, ['not_assessed' => []]);
        $this->assertSame(['soil_model', 'assumptions'], array_column($c['reasons'], 'code'));
        $this->assertSame('medium', $c['level']); // 2 reasons

        $c = $s->confidence(['soil' => null, 'profile' => ['season_rain' => ['n' => 20]],
            'location' => ['is_preset' => false, 'distance_km' => 80]], ['not_assessed' => ['soil', 'terrain', 'fire']]);
        $codes = array_column($c['reasons'], 'code');
        foreach (['soil_missing', 'assumptions', 'missing', 'far_point', 'few_seasons'] as $code) {
            $this->assertContains($code, $codes);
        }
        $this->assertSame('low', $c['level']);
        $this->assertSame(['terrain', 'fire'], $c['reasons'][array_search('missing', $codes)]['sources']);
    }

    public function test_full_report_reuses_the_planner_and_never_grades_the_land_by_average(): void
    {
        $rain = [];
        foreach (range(1982, 2026) as $i => $y) {
            $rain[$y] = 350 + ($i % 4) * 80; // 350–590 mm
        }
        $profile = $this->profile($rain, heatMedian: 8);
        $planner = new RotationPlanner(config('crops'));
        $input = ['texture' => 'clay_loam', 'ph' => 7.9, 'organic_matter' => 'medium', 'soil_source' => 'soilgrids',
            'history' => [null, null], 'weights' => ['soil' => 50, 'water' => 50, 'stability' => 50]];
        $soil = ['texture' => 'clay_loam', 'texture_group' => 'medium', 'clay' => 35, 'sand' => 30, 'silt' => 35, 'ph' => 7.9,
            'soc' => 9.0, 'om_percent' => 1.6, 'organic_matter' => 'medium', 'nitrogen' => 1.1,
            'sample' => ['lat' => 33.9, 'lon' => -5.5], 'source' => 'SoilGrids 250 m', 'fetched_at' => '2026-11-14'];

        $r = $this->svc()->report([
            'soil' => $soil, 'profile' => $profile, 'irrigated' => false, 'hectares' => 12.5,
            'plans' => ['rainfed' => $planner->plan($input + ['irrigated' => false], $profile),
                'irrigated' => $planner->plan($input + ['irrigated' => true], $profile)],
            'location' => ['is_preset' => true, 'distance_km' => null], 'missing' => ['terrain', 'fire'],
        ]);

        $this->assertContains($r['summary']['crop'], config('land_check.reference_use.value'));
        $ref = $r['crops'][$r['summary']['crop']]['rainfed'];
        $this->assertSame($this->svc()->worst($ref['factors']), $r['summary']['class']);
        $this->assertCount(13, $r['crops']);                       // the catalog without fallow
        $this->assertCount(3, $r['rotations']);                    // the planner's top 3
        $this->assertLessThanOrEqual(3, count($r['summary']['opportunities']));
        $this->assertSame('N', $r['crops']['sugar_beet']['rainfed']['class']);
        $this->assertSame(['terrain', 'fire', 'irrigation'], $r['not_assessed']); // no water inputs given
        $this->assertNotEmpty($r['assumptions']);
        foreach ($r['assumptions'] as $path) {
            $this->assertSame('assumption', data_get(config(), $path . '.source'), $path);
        }
    }

    public function test_every_land_check_boundary_has_a_source_or_the_assumption_tag(): void
    {
        $walk = function (array $node, string $path) use (&$walk) {
            if (array_key_exists('value', $node)) {
                $this->assertNotEmpty($node['source'] ?? null, "$path has no source");

                return;
            }
            foreach ($node as $k => $child) {
                if (is_array($child)) {
                    $walk($child, "$path.$k");
                }
            }
        };
        foreach (['factors', 'confidence', 'reference_use'] as $section) {
            $walk(config("land_check.$section"), $section);
        }
        $this->assertNotEmpty(config('land_check.framework.source'));
        $this->assertNotEmpty(config('land_check.factors.texture.source'));
    }
}
