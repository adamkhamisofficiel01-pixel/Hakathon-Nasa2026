<?php

namespace Tests\Unit;

use App\Services\RotationPlanner;
use App\Services\SeasonIndicators;
use PHPUnit\Framework\TestCase;

class RotationPlannerTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        $this->config = require __DIR__ . '/../../config/crops.php';
    }

    /** Season profile built from plain series, with the same statistics as NasaPowerService::seasonProfile(). */
    private function stats(array $series, string $confidence = 'none', float $slope = 0.0): array
    {
        ksort($series);
        $v = array_values($series);
        $base = array_filter($series, fn ($y) => $y >= 1991 && $y <= 2020, ARRAY_FILTER_USE_KEY);
        $recent = array_slice($series, -10, null, true);

        return [
            'n' => count($v), 'from' => array_key_first($series), 'to' => array_key_last($series),
            'median' => SeasonIndicators::percentile($v, 50), 'p20' => SeasonIndicators::percentile($v, 20), 'p80' => SeasonIndicators::percentile($v, 80),
            'recent_mean' => array_sum($recent) / count($recent), 'recent_from' => array_key_first($recent), 'recent_to' => array_key_last($recent),
            'baseline_mean' => count($base) >= 25 ? array_sum($base) / count($base) : null,
            'slope_per_decade' => $slope, 'p_value' => null, 'confidence' => $confidence, 'series' => $series,
        ];
    }

    /** 45 seasons (1982–2026): rain alternates around $rain; spring heat days rise from $heat0 to $heat1. */
    private function profile(float $rain = 400, float $heat0 = 5, float $heat1 = 5, string $heatConf = 'none'): array
    {
        $r = $h = $f = $d = $w = [];
        foreach (range(1982, 2026) as $i => $y) {
            $r[$y] = $rain + ($i % 3 - 1) * 0.3 * $rain;          // −30 %, 0, +30 %
            $h[$y] = round($heat0 + ($heat1 - $heat0) * $i / 44);
            $f[$y] = 1.0;
            $d[$y] = 20.0;
            $w[$y] = 0.5 + ($i % 2) * 0.1;
        }

        return [
            'season_rain' => $this->stats($r),
            'spring_heat_days' => $this->stats($h, $heatConf, ($heat1 - $heat0) / 4.5),
            'frost_days' => $this->stats($f),
            'season_dry_spell' => $this->stats($d),
            'season_gwetroot' => $this->stats($w),
        ];
    }

    private function input(array $over = []): array
    {
        return $over + [
            'texture' => 'clay_loam', 'ph' => 7.5, 'organic_matter' => 'medium', 'soil_source' => 'soilgrids',
            'history' => ['durum_wheat', 'soft_wheat'], 'irrigated' => false,
            'weights' => ['soil' => 50, 'water' => 50, 'stability' => 50],
        ];
    }

    private function planner(?array $onlyCrops = null): RotationPlanner
    {
        $config = $this->config;
        if ($onlyCrops) {
            $config['crops'] = array_intersect_key($config['crops'], array_flip($onlyCrops));
        }

        return new RotationPlanner($config);
    }

    /** All reasons of the rejected sequences, as code => count. */
    private function reasonCodes(array $result): array
    {
        $codes = [];
        foreach ($result['rejected'] as $r) {
            foreach ($r['reasons'] as $reason) {
                $codes[$reason['code']] = ($codes[$reason['code']] ?? 0) + 1;
            }
        }

        return $codes;
    }

    private function find(array $rejected, array $seq): ?array
    {
        foreach ($rejected as $r) {
            if ($r['sequence'] === $seq) {
                return $r;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ hard filters

    public function test_every_sequence_is_either_scored_or_rejected_with_a_reason(): void
    {
        $result = $this->planner()->plan($this->input(), $this->profile());
        $n = count($this->config['crops']);

        $this->assertSame($n ** 3, $result['accepted_count'] + count($result['rejected']));
        foreach ($result['rejected'] as $r) {
            $this->assertNotEmpty($r['reasons']);
        }
        $this->assertCount(3, $result['top']);
    }

    public function test_more_than_two_cereals_in_a_row_counting_the_last_crops_is_rejected(): void
    {
        $result = $this->planner()->plan($this->input(), $this->profile()); // last two seasons: wheat, wheat

        $r = $this->find($result['rejected'], ['barley', 'chickpea', 'durum_wheat']);
        $this->assertSame([['code' => 'cereal_run', 'season' => 1, 'max' => 2]], $r['reasons']);
        foreach ($result['top'] as $t) {
            $this->assertNotSame('cereal', $this->config['crops'][$t['sequence'][0]]['family']);
        }

        // With an unknown history, a cereal can start; three cereals in the plan are still rejected.
        $free = $this->planner()->plan($this->input(['history' => [null, null]]), $this->profile());
        $this->assertNull($this->find($free['rejected'], ['barley', 'chickpea', 'durum_wheat']));
        $this->assertSame('cereal_run', $this->find($free['rejected'], ['barley', 'oats', 'durum_wheat'])['reasons'][0]['code']);
    }

    public function test_same_legume_twice_in_a_row_is_rejected_but_different_legumes_are_not(): void
    {
        $result = $this->planner()->plan($this->input(['history' => ['chickpea', 'durum_wheat']]), $this->profile());

        $this->assertSame('same_legume', $this->find($result['rejected'], ['chickpea', 'barley', 'lentil'])['reasons'][0]['code']);
        $this->assertSame('same_legume', $this->find($result['rejected'], ['barley', 'lentil', 'lentil'])['reasons'][0]['code']);
        $this->assertNull($this->find($result['rejected'], ['lentil', 'barley', 'faba_bean']));
    }

    public function test_ph_texture_and_irrigation_filters_record_the_crop_and_value(): void
    {
        // pH 9.2: rapeseed (Ecocrop max 8.0 + 0.5 tolerance) is out; chickpea (max 9.5) stays.
        // Sandy soil ("light"): durum and soft wheat (medium / heavy only) are out.
        $result = $this->planner()->plan($this->input(['ph' => 9.2, 'texture' => 'loamy_sand']), $this->profile());
        $why = $result['why_not'];

        $this->assertSame(['code' => 'ph', 'crop' => 'rapeseed', 'ph' => 9.2, 'min' => 5.5, 'max' => 8.0], $why['rapeseed']['excluded'][0]);
        $durum = array_column($why['durum_wheat']['excluded'], null, 'code');   // pH 9.2 > 8.5 + 0.5, and a light soil
        $this->assertSame(['ph', 'texture'], array_keys($durum));
        $this->assertSame('light', $durum['texture']['group']);
        $this->assertSame('irrigated_only', $why['maize']['excluded'][0]['code']);
        $this->assertArrayNotHasKey('excluded', $why['chickpea'] ?? []);

        $codes = $this->reasonCodes($result);
        foreach (['ph', 'texture', 'irrigated_only', 'cereal_run'] as $code) {
            $this->assertArrayHasKey($code, $codes);
        }

        // On an irrigated field the irrigated-only crops are allowed again.
        $irr = $this->planner()->plan($this->input(['irrigated' => true]), $this->profile());
        $this->assertArrayNotHasKey('irrigated_only', $this->reasonCodes($irr));
    }

    public function test_at_most_one_fallow(): void
    {
        $result = $this->planner()->plan($this->input(), $this->profile());

        $this->assertSame([['code' => 'fallow_count', 'max' => 1]], $this->find($result['rejected'], ['fallow', 'chickpea', 'fallow'])['reasons']);
    }

    // ------------------------------------------------------------------ scoring

    public function test_soil_score_rises_with_legumes(): void
    {
        $p = $this->planner();
        $in = $this->input();

        // Replacing a cereal by a legume never lowers the soil-health score.
        $cereal = $p->soilScore(['rapeseed', 'soft_wheat', 'barley'], ['chickpea', null], $in);
        $legume = $p->soilScore(['rapeseed', 'soft_wheat', 'chickpea'], ['chickpea', null], $in);
        $this->assertGreaterThan($cereal, $legume);

        $one = $p->soilScore(['chickpea', 'barley', 'rapeseed'], ['durum_wheat', null], $in);
        $two = $p->soilScore(['chickpea', 'barley', 'lentil'], ['durum_wheat', null], $in);
        $this->assertGreaterThan($one, $two);

        // Breaking a cereal run scores better than continuing it.
        $this->assertGreaterThan(
            $p->soilScore(['barley', 'chickpea', 'soft_wheat'], ['durum_wheat', null], $in),
            $p->soilScore(['chickpea', 'barley', 'faba_bean'], ['durum_wheat', null], $in),
        );
    }

    public function test_sliders_weight_the_criteria(): void
    {
        $p = $this->planner();
        $profile = $this->profile(300, 5, 15, 'strong');

        $soilOnly = $p->plan($this->input(['weights' => ['soil' => 100, 'water' => 0, 'stability' => 0]]), $profile);
        $waterOnly = $p->plan($this->input(['weights' => ['soil' => 0, 'water' => 100, 'stability' => 0]]), $profile);

        foreach ($soilOnly['top'] as $t) {
            $this->assertEqualsWithDelta($t['criteria']['soil'], $t['score'], 1);
        }
        foreach ($waterOnly['top'] as $t) {
            $this->assertEqualsWithDelta($t['criteria']['water'], $t['score'], 1);
        }
        // The best rotation for water has at least as much water safety as the best rotation for soil.
        $this->assertGreaterThanOrEqual($soilOnly['top'][0]['criteria']['water'], $waterOnly['top'][0]['criteria']['water']);
    }

    public function test_scenarios_replay_dry_normal_and_hot_years_from_the_record(): void
    {
        $profile = $this->profile(400, 5, 25, 'strong');
        $s = $this->planner()->scenarios($profile);

        $this->assertSame([$profile['season_rain']['p20'], $profile['spring_heat_days']['median']], $s['dry']);
        $this->assertSame([$profile['season_rain']['median'], $profile['spring_heat_days']['median']], $s['normal']);
        $this->assertSame([$profile['season_rain']['median'], $profile['spring_heat_days']['p80']], $s['hot']);

        $result = $this->planner()->plan($this->input(), $profile);
        foreach ($result['top'] as $t) {
            $this->assertLessThanOrEqual($t['scenarios']['normal'], $t['scenarios']['dry']);
            $this->assertLessThanOrEqual($t['scenarios']['normal'], $t['scenarios']['hot']);
            $this->assertSame(min($t['scenarios']), $t['criteria']['stability']); // stability = worst year
        }
    }

    public function test_rising_spring_heat_lowers_resilience_of_heat_sensitive_crops(): void
    {
        $flat = $this->planner()->plan($this->input(), $this->profile(400, 8, 8));
        $hot = $this->planner()->plan($this->input(), $this->profile(400, 4, 20, 'strong'));
        $unclear = $this->planner()->plan($this->input(), $this->profile(400, 4, 20, 'none'));

        // Wheat (flowering threshold 31 °C) is heat sensitive: its resilience drops when spring heat rises…
        $this->assertTrue($hot['crops']['soft_wheat']['heat_sensitive']);
        $this->assertLessThan($flat['crops']['soft_wheat']['resilience'], $hot['crops']['soft_wheat']['resilience']);
        // …and a rise without statistical evidence counts only half.
        $this->assertGreaterThan($hot['crops']['soft_wheat']['resilience'], $unclear['crops']['soft_wheat']['resilience']);
        // Chickpea (35 °C) is not counted as heat sensitive: unchanged.
        $this->assertFalse($hot['crops']['chickpea']['heat_sensitive']);
        $this->assertSame($flat['crops']['chickpea']['resilience'], $hot['crops']['chickpea']['resilience']);
    }

    public function test_water_share_counts_recent_seasons_double(): void
    {
        $p = $this->planner();
        // 45 seasons; enough rain (400 mm) except the last 10 (150 mm). Need: 300 mm.
        $rain = [];
        foreach (range(1982, 2026) as $y) {
            $rain[$y] = $y > 2016 ? 150.0 : 400.0;
        }

        [$share, $met, $total] = $p->waterShare($rain, null, 300);

        $this->assertSame([35, 45], [$met, $total]);
        $this->assertSame(round(100 * 35 / 55, 1), $share); // 35 old seasons × 1 / (35 + 10 × 2)
        $this->assertLessThan(100 * 35 / 45, $share);
    }

    public function test_root_zone_wetness_makes_up_for_a_slightly_short_season(): void
    {
        $p = $this->planner();
        $rain = [2001 => 270.0, 2002 => 270.0];      // 90 % of a 300 mm need
        $wet = ['median' => 0.5, 'series' => [2001 => 0.6, 2002 => 0.4]];

        [, $met] = $p->waterShare($rain, $wet, 300);

        $this->assertSame(1, $met); // only 2001, when the root zone was wetter than usual
    }

    public function test_ordering_is_stable_and_top_rotations_start_differently(): void
    {
        $a = $this->planner()->plan($this->input(), $this->profile());
        $b = $this->planner()->plan($this->input(), $this->profile());

        $this->assertSame(array_column($a['top'], 'sequence'), array_column($b['top'], 'sequence'));
        $scores = array_column($a['top'], 'score');
        $sorted = $scores;
        rsort($sorted);
        $this->assertSame($sorted, $scores);
        $firsts = array_map(fn ($t) => $t['sequence'][0], $a['top']);
        $this->assertSame($firsts, array_values(array_unique($firsts)));
    }

    // ------------------------------------------------------------------ explanation and confidence

    public function test_drivers_explain_the_rotation(): void
    {
        $result = $this->planner()->plan($this->input(), $this->profile(400, 4, 20, 'strong'));
        $codes = array_column($result['top'][0]['drivers'], 'code');

        $this->assertGreaterThanOrEqual(2, count($codes));
        $this->assertLessThanOrEqual(4, count($codes));
        $this->assertContains($codes[0], ['break_cereal_nitrogen', 'break_cereal', 'break_cereal_fallow']);
        $this->assertContains('water_share', $codes);
        $this->assertTrue(in_array('heat_rising', $codes, true) || in_array('heat_rising_tolerant', $codes, true));

        $irr = $this->planner()->plan($this->input(['irrigated' => true]), $this->profile());
        $this->assertContains('irrigation', array_column($irr['top'][0]['drivers'], 'code'));
    }

    public function test_confidence_levels(): void
    {
        // Only fully sourced crops (soft wheat, rapeseed) + fallow → high.
        $sourced = $this->planner(['soft_wheat', 'rapeseed', 'fallow']);
        $in = $this->input(['history' => [null, null], 'ph' => 7.5]);
        $this->assertSame('high', $sourced->plan($in, $this->profile())['top'][0]['confidence']['level']);

        // pH 8.3 is above rapeseed's Ecocrop max (8.0) but within the tolerance → medium, and the rule is named.
        $r = $sourced->plan(['ph' => 8.3] + $in, $this->profile());
        $withRapeseed = array_values(array_filter($r['top'], fn ($t) => in_array('rapeseed', $t['sequence'], true)))[0];
        $this->assertSame('medium', $withRapeseed['confidence']['level']);
        $this->assertContains('rules.ph_tolerance', $withRapeseed['confidence']['assumptions']);

        // A crop with an 'assumption' value (barley heat threshold) → medium.
        $barley = $this->planner(['barley', 'rapeseed', 'fallow'])->plan($in, $this->profile());
        foreach ($barley['top'] as $t) {
            if (in_array('barley', $t['sequence'], true)) {
                $this->assertSame('medium', $t['confidence']['level']);
                $this->assertContains('crops.barley.heat_flowering', $t['confidence']['assumptions']);
            }
        }

        // No soil from SoilGrids or the farmer → low, whatever the crops.
        $none = $sourced->plan(['texture' => null, 'ph' => null, 'soil_source' => 'none'] + $in, $this->profile());
        $this->assertSame('low', $none['top'][0]['confidence']['level']);
    }

    // ------------------------------------------------------------------ catalog

    public function test_every_crop_number_has_a_source_or_the_assumption_tag(): void
    {
        $fields = ['water_need', 'rainfed_min', 'heat_flowering', 'frost_kill', 'ph', 'textures', 'fixes_nitrogen', 'residue'];
        foreach ($this->config['crops'] as $key => $crop) {
            foreach ($fields as $f) {
                $this->assertArrayHasKey($f, $crop, "$key.$f");
                $this->assertNotEmpty($crop[$f]['source'] ?? null, "$key.$f has no source");
                if (($crop[$f]['url'] ?? null) !== null) {
                    $this->assertStringStartsWith('https://', $crop[$f]['url'], "$key.$f url");
                }
            }
            $this->assertNotEmpty($crop['calendar_source'], "$key calendar");
            foreach (['fr', 'ar', 'ary'] as $l) {
                $this->assertNotEmpty($crop['names'][$l], "$key name $l");
            }
            $this->assertContains($crop['family'], array_keys($this->config['families']), "$key family");
        }
        foreach ([...array_values($this->config['thresholds']), ...array_values($this->config['rules'])] as $rule) {
            $this->assertNotEmpty($rule['source']);
        }
        // Every 'assumption' explains itself or is a plain tag listed in the README.
        $readme = file_get_contents(__DIR__ . '/../../README.md');
        $this->assertStringContainsString('assumption', $readme);
    }
}

