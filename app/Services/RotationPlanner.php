<?php

namespace App\Services;

/**
 * The rotation planner (pure PHP, no I/O, no framework calls).
 *
 * Question answered: "On my field, with my soil and a shifting climate, which crop rotation should I consider for
 * the next 3 seasons, and why?"
 *
 * 1. Enumerate every 3-season sequence of the crop catalog, after the farmer's last two crops.
 * 2. Hard filters, each with a recorded reason: pH and texture outside the crop's range, irrigated-only crops on a
 *    rainfed field, more than 2 cereals in a row (counting the last crops), the same legume twice in a row (or the
 *    same non-cereal crop twice, except perennials), more than one fallow.
 * 3. Score each remaining sequence 0–100 on four transparent criteria:
 *    soil health, water / drought safety, climate-shift resilience, stability across dry / normal / hot years.
 * 4. Weight them with the farmer's three sliders (soil health → soil; water → water; stability → resilience and
 *    stability), return the top 3 rotations (each starting with a different crop) and every rejected sequence.
 * 5. Explain each rotation with "drivers" (codes + numbers) that the presenter turns into fr / ar / ary sentences.
 * 6. Confidence: low if the soil came from neither SoilGrids nor the farmer; medium if any 'assumption' value was
 *    used; high otherwise.
 *
 * All numbers come from config/crops.php (crop values with sources, rules, design weights).
 */
class RotationPlanner
{
    public const SEASONS = 3;
    public const CRITERIA = ['soil', 'water', 'resilience', 'stability'];

    private array $crops;
    private array $rules;
    private array $w;

    /**
     * @param  array  $config  the whole config/crops.php array
     */
    public function __construct(array $config)
    {
        $this->crops = $config['crops'];
        $this->rules = $config['rules'];
        $this->w = $config['scoring'];
    }

    /**
     * @param  array  $input  [
     *     'texture' => USDA class|null, 'ph' => float|null, 'organic_matter' => low|medium|high|null,
     *     'soil_source' => soilgrids|farmer|mixed|none,
     *     'history' => [last crop, crop before] (catalog key, 'other' or null = unknown),
     *     'irrigated' => bool,
     *     'weights' => ['soil' => 0–100, 'water' => 0–100, 'stability' => 0–100],
     * ]
     * @param  array  $profile  NasaPowerService::seasonProfile() (season_rain and spring_heat_days are required)
     */
    public function plan(array $input, array $profile): array
    {
        $input += ['texture' => null, 'ph' => null, 'organic_matter' => null, 'soil_source' => 'none',
            'history' => [null, null], 'irrigated' => false, 'weights' => []];
        $history = array_values($input['history']) + [null, null];
        $weights = $this->weights($input['weights']);

        $cropInfo = [];
        foreach ($this->crops as $key => $crop) {
            $cropInfo[$key] = $this->cropFacts($key, $crop, $input, $profile);
        }

        $keys = array_keys($this->crops);
        $accepted = $rejected = [];

        foreach ($keys as $a) {
            foreach ($keys as $b) {
                foreach ($keys as $c) {
                    $seq = [$a, $b, $c];
                    $reasons = $this->filters($seq, $history, $cropInfo, $input);
                    if ($reasons) {
                        $rejected[] = ['sequence' => $seq, 'reasons' => $reasons];
                        continue;
                    }
                    $accepted[] = $this->score($seq, $history, $cropInfo, $input, $profile, $weights);
                }
            }
        }

        // Stable order: score (desc), then the sequence itself (asc), so equal scores never flip between runs.
        usort($accepted, fn ($x, $y) => [$y['score'], implode(',', $x['sequence'])] <=> [$x['score'], implode(',', $y['sequence'])]);

        $top = [];
        $firsts = [];
        foreach ($accepted as $s) {
            if (! in_array($s['sequence'][0], $firsts, true)) {
                $firsts[] = $s['sequence'][0];
                $top[] = $s + [
                    'drivers' => $this->drivers($s, $history, $cropInfo, $input, $profile),
                    'confidence' => $this->confidence($s['sequence'], $cropInfo, $input),
                ];
            }
            if (count($top) === 3) {
                break;
            }
        }

        return [
            'top' => $top,
            'rejected' => $rejected,
            'why_not' => $this->whyNot($top, $accepted, $rejected, $cropInfo),
            'accepted_count' => count($accepted),
            'weights' => $weights,
            'crops' => array_map(fn ($i) => array_intersect_key($i, array_flip(['fallow', 'water_share', 'water_met', 'water_total', 'irrigation_mm', 'resilience', 'heat_sensitive', 'frost_sensitive', 'excluded'])), $cropInfo),
        ];
    }

    // ------------------------------------------------------------------ per-crop facts

    /** Everything about one crop on this field that does not depend on the sequence. */
    private function cropFacts(string $key, array $crop, array $input, array $profile): array
    {
        $isFallow = $crop['family'] === 'fallow';
        $info = [
            'family' => $crop['family'],
            'fallow' => $isFallow,
            'excluded' => [],           // crop-level hard-filter reasons
            'assumptions' => [],        // which 'assumption' values this crop relies on in the scoring
            'ph_tolerance_used' => false,
            'heat_sensitive' => false,
            'frost_sensitive' => false,
        ];

        // Hard filters that depend only on the crop.
        if ($crop['irrigated_only'] && ! $input['irrigated']) {
            $info['excluded'][] = ['code' => 'irrigated_only', 'crop' => $key];
        }
        if ($input['ph'] !== null && ! $isFallow) {
            $tol = (float) $this->rules['ph_tolerance']['value'];
            $ph = (float) $input['ph'];
            if ($ph < $crop['ph']['min'] - $tol || $ph > $crop['ph']['max'] + $tol) {
                $info['excluded'][] = ['code' => 'ph', 'crop' => $key, 'ph' => $ph, 'min' => $crop['ph']['min'], 'max' => $crop['ph']['max']];
            } elseif ($ph < $crop['ph']['min'] || $ph > $crop['ph']['max']) {
                $info['ph_tolerance_used'] = true;
                $info['assumptions'][] = 'rules.ph_tolerance';
            }
        }
        if ($input['texture'] !== null && ! $isFallow) {
            $group = SoilMath::textureGroup($input['texture']);
            if (! in_array($group, $crop['textures']['value'], true)) {
                $info['excluded'][] = ['code' => 'texture', 'crop' => $key, 'texture' => $input['texture'], 'group' => $group];
            }
        }

        if ($isFallow) {
            return $info + ['water_share' => 100.0, 'water_met' => null, 'water_total' => null, 'irrigation_mm' => 0,
                'water' => 100.0, 'resilience' => 100.0, 'scenarios' => ['dry' => 100.0, 'normal' => 100.0, 'hot' => 100.0]];
        }

        // Which sourced values the scoring uses for this crop.
        foreach (['rainfed_min', 'heat_flowering', 'frost_kill'] as $field) {
            if (($crop[$field]['source'] ?? null) === 'assumption') {
                $info['assumptions'][] = "crops.$key.$field";
            }
        }
        foreach (['ph', 'textures'] as $field) {
            if (($crop[$field]['source'] ?? null) === 'assumption' && $input[$field === 'ph' ? 'ph' : 'texture'] !== null) {
                $info['assumptions'][] = "crops.$key.$field";
            }
        }

        $info['heat_sensitive'] = $crop['heat_flowering']['value'] !== null
            && $crop['heat_flowering']['value'] <= $this->rules['heat_sensitive_up_to']['value'];
        $info['frost_sensitive'] = $crop['frost_kill']['value'] !== null
            && $crop['frost_kill']['value'] >= $this->rules['frost_sensitive_from']['value'];

        // ---- Water / drought safety
        $rainMin = (float) $crop['rainfed_min']['value'];
        $rain = $profile['season_rain']['series'] ?? [];
        if ($input['irrigated']) {
            $need = ($crop['water_need']['min'] + $crop['water_need']['max']) / 2;
            $irrigation = max(0, $need - (float) ($profile['season_rain']['median'] ?? 0));
            $info['irrigation_mm'] = (int) round($irrigation, -1);
            $info['water'] = $this->clamp(100 * (1 - $irrigation / $this->w['water']['irrigation_zero_score_mm']));
            $info['water_share'] = null;
            $info['water_met'] = $info['water_total'] = null;
        } else {
            [$share, $met, $total] = $this->waterShare($rain, $profile['season_gwetroot'] ?? null, $rainMin);
            $info['water'] = $share;
            $info['water_share'] = $share;
            $info['water_met'] = $met;
            $info['water_total'] = $total;
            $info['irrigation_mm'] = null;
        }

        // ---- Climate-shift resilience
        $info['resilience'] = $this->resilience($info, $rainMin, $input['irrigated'], $profile);

        // ---- Stability: the same crop replayed in a dry, a normal and a hot year taken from the real record
        $info['scenarios'] = [];
        foreach ($this->scenarios($profile) as $name => [$rainS, $heatS]) {
            $water = $input['irrigated'] || $rainMin <= 0
                ? 1.0
                : $this->clamp01(($rainS / $rainMin - $this->w['stability']['water_zero_ratio']) / (1 - $this->w['stability']['water_zero_ratio']));
            $st = $this->w['stability'];
            $heat = $info['heat_sensitive']
                ? max($st['heat_floor_sensitive'], 1 - $heatS * $st['heat_loss_sensitive'])
                : max($st['heat_floor_tolerant'], 1 - $heatS * $st['heat_loss_tolerant']);
            $info['scenarios'][$name] = round(100 * $water * $heat, 1);
        }

        return $info;
    }

    /**
     * Share of historical seasons where the season's rain met the crop's rainfed minimum (the last N seasons count
     * more, so the shift is reflected). A season slightly short of rain (≥ wetness_proxy_ratio × need) still counts
     * as met when the root-zone soil wetness was at or above its median: stored water made up for it.
     *
     * @return array{0: float, 1: int, 2: int} [weighted share %, seasons met, seasons]
     */
    public function waterShare(array $rain, ?array $wetness, float $rainMin): array
    {
        if (! $rain) {
            return [0.0, 0, 0];
        }
        ksort($rain);
        $wet = $wetness['series'] ?? [];
        $wetMedian = $wetness['median'] ?? null;
        $recent = array_slice(array_keys($rain), -$this->w['water']['recent_seasons']);
        $ratio = $this->w['water']['wetness_proxy_ratio'];

        $sumW = $sumMet = 0.0;
        $met = 0;
        foreach ($rain as $year => $mm) {
            $ok = $mm >= $rainMin
                || ($wetMedian !== null && isset($wet[$year]) && $mm >= $ratio * $rainMin && $wet[$year] >= $wetMedian);
            $weight = in_array($year, $recent, true) ? $this->w['water']['recent_weight'] : 1;
            $sumW += $weight;
            $sumMet += $ok ? $weight : 0;
            $met += $ok ? 1 : 0;
        }

        return [round(100 * $sumMet / $sumW, 1), $met, count($rain)];
    }

    /** 100 minus penalties for conditions that got worse for this crop in the last 10 seasons vs 1991–2020. */
    private function resilience(array $info, float $rainMin, bool $irrigated, array $profile): float
    {
        $r = $this->w['resilience'];
        $delta = function (?array $p) {
            if (! $p || $p['baseline_mean'] === null) {
                return [0.0, 1.0];
            }
            $factor = $p['confidence'] === 'none' ? $this->w['resilience']['unclear_trend_factor'] : 1.0;

            return [$p['recent_mean'] - $p['baseline_mean'], $factor];
        };

        $penalty = 0.0;
        if ($info['heat_sensitive']) {
            [$d, $f] = $delta($profile['spring_heat_days'] ?? null);
            $penalty += min($r['heat_max'], max(0, $d * $r['heat_points_per_day'])) * $f;
        }
        if ($info['frost_sensitive']) {
            [$d, $f] = $delta($profile['frost_days'] ?? null);
            $penalty += min($r['frost_max'], max(0, $d * $r['frost_points_per_day'])) * $f;
        }
        if (! $irrigated) {
            $rain = $profile['season_rain'] ?? null;
            [$d, $f] = $delta($rain);
            if ($d < 0 && $rain && $rain['baseline_mean'] > 0) {
                $pct = -$d / $rain['baseline_mean'] * 100;
                $sensitivity = min(1.5, $rainMin / max(1, $rain['median']));
                $penalty += min($r['dry_max'], $pct * $sensitivity * $r['dry_points_per_pct']) * $f;
            }
            [$d, $f] = $delta($profile['season_dry_spell'] ?? null);
            $penalty += min($r['spell_max'], max(0, $d * $r['spell_points_per_day'])) * $f;
        }

        return round($this->clamp(100 - $penalty), 1);
    }

    /** @return array<string, array{0: float, 1: float}> scenario => [season rain, spring heat days] */
    public function scenarios(array $profile): array
    {
        $rain = $profile['season_rain'];
        $heat = $profile['spring_heat_days'];

        return [
            'dry' => [$rain['p20'], $heat['median']],
            'normal' => [$rain['median'], $heat['median']],
            'hot' => [$rain['median'], $heat['p80']],
        ];
    }

    // ------------------------------------------------------------------ filters

    /** Reasons this sequence is rejected (empty = accepted). */
    private function filters(array $seq, array $history, array $info, array $input): array
    {
        $reasons = [];
        foreach ($seq as $i => $crop) {
            foreach ($info[$crop]['excluded'] as $r) {
                $reasons[] = $r + ['season' => $i + 1];
            }
        }

        // No more than N cereals in a row, counting the farmer's last two crops ([before, last, s1, s2, s3]).
        $chain = [$history[1], $history[0], ...$seq];
        $run = 0;
        $max = (int) $this->rules['max_consecutive_cereals']['value'];
        foreach ($chain as $i => $crop) {
            $run = ($crop !== null && ($this->crops[$crop]['family'] ?? null) === 'cereal') ? $run + 1 : 0;
            if ($run > $max && $i >= 2) {
                $reasons[] = ['code' => 'cereal_run', 'season' => $i - 1, 'max' => $max];
                break;
            }
        }

        // The same legume (species) twice in a row, or the same non-cereal crop twice in a row (perennials excepted).
        $pairs = [$history[0], ...$seq];
        for ($i = 1; $i < count($pairs); $i++) {
            [$prev, $cur] = [$pairs[$i - 1], $pairs[$i]];
            if ($prev === null || ! isset($this->crops[$prev]) || $this->crops[$cur]['perennial']) {
                continue;
            }
            $p = $this->crops[$prev];
            $c = $this->crops[$cur];
            if ($p['family'] === 'legume' && $c['family'] === 'legume' && $p['species'] === $c['species']) {
                $reasons[] = ['code' => 'same_legume', 'season' => $i, 'crop' => $cur];
            } elseif ($prev === $cur && ! in_array($c['family'], ['cereal', 'legume', 'fallow'], true)) {
                $reasons[] = ['code' => 'same_crop', 'season' => $i, 'crop' => $cur];
            }
        }

        // At most N fallows.
        $fallows = count(array_filter($seq, fn ($c) => $this->crops[$c]['family'] === 'fallow'));
        if ($fallows > $this->rules['max_fallows']['value']) {
            $reasons[] = ['code' => 'fallow_count', 'max' => (int) $this->rules['max_fallows']['value']];
        }

        return $reasons;
    }

    // ------------------------------------------------------------------ scoring

    private function score(array $seq, array $history, array $info, array $input, array $profile, array $weights): array
    {
        $soil = $this->soilScore($seq, $history, $input);

        // Water, resilience and stability are averaged over the CROPPED seasons: a fallow is neutral there
        // (it is neither a risk nor a harvest); its benefit is counted in soil health only.
        $cropped = array_values(array_filter($seq, fn ($c) => ! $info[$c]['fallow']));
        $mean = fn (callable $f) => round(array_sum(array_map($f, $cropped)) / count($cropped), 1);
        $water = $mean(fn ($c) => $info[$c]['water']);
        $resilience = $mean(fn ($c) => $info[$c]['resilience']);

        $scenarios = [];
        foreach (['dry', 'normal', 'hot'] as $s) {
            $scenarios[$s] = $mean(fn ($c) => $info[$c]['scenarios'][$s]);
        }
        $stability = min($scenarios); // how well the plan holds in its worst year

        $criteria = ['soil' => $soil, 'water' => $water, 'resilience' => $resilience, 'stability' => $stability];
        $total = $weights['soil'] + $weights['water'] + $weights['stability'];
        $score = ($weights['soil'] * $soil + $weights['water'] * $water + $weights['stability'] * ($resilience + $stability) / 2) / $total;

        return [
            'sequence' => $seq,
            'score' => (int) round($score),
            'criteria' => array_map(fn ($v) => (int) round($v), $criteria),
            'scenarios' => array_map(fn ($v) => (int) round($v), $scenarios),
        ];
    }

    /** Soil health 0–100: legumes, residue, family diversity, breaking cereal runs, cover on poor soils, repeats. */
    public function soilScore(array $seq, array $history, array $input): float
    {
        $w = $this->w['soil'];
        $score = $w['base'];
        $families = [];

        foreach ($seq as $c) {
            $crop = $this->crops[$c];
            $families[$crop['family']] = true;
            if ($crop['fixes_nitrogen']['value']) {
                $score += $w['legume'];
            }
            $score += $w['residue'][$crop['residue']['value']] ?? 0;
            if ($input['organic_matter'] === 'low' && ($crop['family'] === 'fallow' || $crop['forage'])) {
                $score += $w['cover_low_om'];
            }
        }
        $score += $w['extra_family'] * (count($families) - 1);

        $last = $history[0] ?? null;
        $lastFamily = $last !== null ? ($this->crops[$last]['family'] ?? null) : null;
        if ($lastFamily === 'cereal' && $this->crops[$seq[0]]['family'] !== 'cereal') {
            $score += $w['break_cereal'];
        }

        $chain = [$lastFamily, ...array_map(fn ($c) => $this->crops[$c]['family'], $seq)];
        for ($i = 1; $i < count($chain); $i++) {
            if ($chain[$i - 1] !== null && $chain[$i - 1] === $chain[$i] && $chain[$i] !== 'fallow') {
                $score += $w['repeat_family'];
            }
        }

        // The same legume, oilseed or root crop twice within the 3 seasons: soil-borne diseases build up.
        foreach (array_count_values($seq) as $c => $n) {
            if ($n > 1 && in_array($this->crops[$c]['family'], ['legume', 'brassica', 'root'], true) && ! $this->crops[$c]['perennial']) {
                $score += $w['repeat_species'] * ($n - 1);
            }
        }

        return $this->clamp($score);
    }

    /** Slider weights (0–100 each); all zero means equal weights. */
    private function weights(array $w): array
    {
        $out = [];
        foreach (['soil', 'water', 'stability'] as $k) {
            $out[$k] = max(0, min(100, (float) ($w[$k] ?? 50)));
        }
        if (array_sum($out) <= 0) {
            $out = ['soil' => 1, 'water' => 1, 'stability' => 1];
        }

        return $out;
    }

    // ------------------------------------------------------------------ explanation

    /** Facts behind a rotation (codes + numbers), turned into sentences by the presenter. 2–4 drivers. */
    private function drivers(array $s, array $history, array $info, array $input, array $profile): array
    {
        $seq = $s['sequence'];
        $out = [];

        // 1. Rotation logic
        $cerealRun = 0;
        foreach ($history as $h) {
            if ($h !== null && ($this->crops[$h]['family'] ?? null) === 'cereal') {
                $cerealRun++;
            } else {
                break;
            }
        }
        $first = $this->crops[$seq[0]];
        $legumeAt = null;
        foreach ($seq as $i => $c) {
            if ($this->crops[$c]['fixes_nitrogen']['value']) {
                $legumeAt = $i;
                break;
            }
        }
        if ($cerealRun > 0 && $first['family'] !== 'cereal') {
            $out[] = ['code' => $first['family'] === 'fallow' ? 'break_cereal_fallow' : ($first['fixes_nitrogen']['value'] ? 'break_cereal_nitrogen' : 'break_cereal'),
                'crop' => $seq[0], 'n' => $cerealRun];
        } elseif ($legumeAt !== null) {
            $out[] = ['code' => 'legume_nitrogen', 'crop' => $seq[$legumeAt], 'season' => $legumeAt + 1,
                'next' => $seq[$legumeAt + 1] ?? null];
        } else {
            $out[] = ['code' => 'diversity', 'families' => count(array_unique(array_map(fn ($c) => $this->crops[$c]['family'], $seq)))];
        }

        // 2. Water: the most water-limited crop of the plan
        $crops = array_values(array_unique(array_filter($seq, fn ($c) => ! $info[$c]['fallow'])));
        if ($crops) {
            if ($input['irrigated']) {
                usort($crops, fn ($a, $b) => [$info[$b]['irrigation_mm'], $a] <=> [$info[$a]['irrigation_mm'], $b]);
                $out[] = ['code' => 'irrigation', 'crop' => $crops[0], 'mm' => $info[$crops[0]]['irrigation_mm']];
            } else {
                usort($crops, fn ($a, $b) => [$info[$a]['water_share'], $a] <=> [$info[$b]['water_share'], $b]);
                $c = $crops[0];
                $out[] = ['code' => 'water_share', 'crop' => $c, 'met' => $info[$c]['water_met'], 'total' => $info[$c]['water_total'],
                    'rain_min' => (int) $this->crops[$c]['rainfed_min']['value']];
            }
        }

        // 3. Spring heat shift
        $heat = $profile['spring_heat_days'] ?? null;
        $sensitive = array_values(array_filter($seq, fn ($c) => $info[$c]['heat_sensitive']));
        if ($heat && $heat['slope_per_decade'] !== null && $heat['slope_per_decade'] > 0 && $heat['confidence'] !== 'none' && $sensitive) {
            $out[] = ['code' => 'heat_rising', 'crop' => $sensitive[0], 'from' => $heat['from'],
                'slope' => $heat['slope_per_decade'], 'recent' => $heat['recent_mean'], 'baseline' => $heat['baseline_mean']];
        } elseif ($heat && $heat['slope_per_decade'] !== null && $heat['slope_per_decade'] > 0 && $heat['confidence'] !== 'none') {
            $out[] = ['code' => 'heat_rising_tolerant', 'from' => $heat['from'], 'slope' => $heat['slope_per_decade']];
        } else {
            $out[] = ['code' => 'heat_no_clear_shift'];
        }

        // 4. Optional: a drier recent decade, a fallow season, or cover on a poor soil
        $rain = $profile['season_rain'] ?? null;
        if (! $input['irrigated'] && $rain && $rain['baseline_mean'] && $rain['recent_mean'] < 0.95 * $rain['baseline_mean']) {
            $out[] = ['code' => 'rain_lower', 'pct' => (int) round(100 * (1 - $rain['recent_mean'] / $rain['baseline_mean'])),
                'from' => $rain['recent_from'], 'to' => $rain['recent_to']];
        } elseif (($i = array_search('fallow', $seq, true)) !== false) {
            $out[] = ['code' => 'fallow_note', 'season' => $i + 1];
        }

        return $out;
    }

    /** high / medium / low, with the values responsible. */
    private function confidence(array $seq, array $info, array $input): array
    {
        $assumptions = [];
        foreach (array_unique($seq) as $c) {
            $assumptions = array_merge($assumptions, $info[$c]['assumptions']);
        }
        $assumptions = array_values(array_unique($assumptions));

        $level = match (true) {
            $input['soil_source'] === 'none' => 'low',
            $assumptions !== [] => 'medium',
            default => 'high',
        };

        return ['level' => $level, 'assumptions' => $assumptions, 'soil_source' => $input['soil_source']];
    }

    /**
     * For every crop that is not in the top 3 rotations: why not. Either a crop-level filter (pH, texture,
     * irrigation), or its best accepted rotation and score, or the sequence rules that excluded it.
     */
    private function whyNot(array $top, array $accepted, array $rejected, array $info): array
    {
        $inTop = [];
        foreach ($top as $t) {
            foreach ($t['sequence'] as $c) {
                $inTop[$c] = true;
            }
        }

        $out = [];
        foreach (array_keys($this->crops) as $c) {
            if (isset($inTop[$c])) {
                continue;
            }
            if ($info[$c]['excluded']) {
                $out[$c] = ['excluded' => array_map(fn ($r) => array_diff_key($r, ['season' => 0]), $info[$c]['excluded'])];
                continue;
            }
            foreach ($accepted as $rank => $s) {
                if (in_array($c, $s['sequence'], true)) {
                    $weakest = array_keys($s['criteria'], min($s['criteria']))[0];
                    $out[$c] = ['best' => ['sequence' => $s['sequence'], 'score' => $s['score'], 'rank' => $rank + 1, 'weakest' => $weakest]];
                    continue 2;
                }
            }
            $codes = [];
            foreach ($rejected as $r) {
                if (in_array($c, $r['sequence'], true)) {
                    foreach ($r['reasons'] as $reason) {
                        $codes[$reason['code']] = true;
                    }
                }
            }
            $out[$c] = ['rules' => array_keys($codes)];
        }

        return $out;
    }

    private function clamp(float $v): float
    {
        return max(0.0, min(100.0, $v));
    }

    private function clamp01(float $v): float
    {
        return max(0.0, min(1.0, $v));
    }
}
