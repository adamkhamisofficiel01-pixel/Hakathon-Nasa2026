<?php

namespace App\Services;

/**
 * Turns the RotationPlanner result (codes and numbers) into the JSON the planner page shows, with every sentence
 * in the current language (fr / ar / ary). The planner itself stays free of any wording.
 */
class PlanPresenter
{
    private array $crops;
    private array $families;
    private string $locale;

    public function __construct(private array $config)
    {
        $this->crops = $config['crops'];
        $this->families = $config['families'];
        $this->locale = app()->getLocale();
    }

    public function present(array $result, array $input, array $profile, array $city): array
    {
        $seasons = $this->seasonLabels();
        $reasonTexts = [];
        $reasonIds = [];
        $rejected = [];
        foreach ($result['rejected'] as $r) {
            $ids = [];
            foreach ($r['reasons'] as $reason) {
                $text = $this->reason($reason);
                $ids[] = $reasonIds[$text] ??= count($reasonTexts);
                if (! isset($reasonTexts[$reasonIds[$text]])) {
                    $reasonTexts[$reasonIds[$text]] = $text;
                }
            }
            $rejected[] = ['s' => $r['sequence'], 'r' => array_values(array_unique($ids))];
        }

        $total = $result['accepted_count'];

        return [
            'city' => $city,
            'seasons' => $seasons,
            'inputs' => $input,
            'crops' => $this->cropList(),
            'rotations' => array_map(fn ($t, $i) => $this->rotation($t, $i + 1, $result, $input), $result['top'], array_keys($result['top'])),
            'why_not' => $this->whyNot($result['why_not'], $total),
            'rejected' => ['count' => count($rejected), 'items' => $rejected, 'reasons' => $reasonTexts],
            'accepted_count' => $total,
            'climate' => $this->climate($profile),
            'caveat' => __('ui.caveat_planner'),
        ];
    }

    /** The next three agricultural seasons (Sep → Aug), e.g. "2026–2027". */
    public function seasonLabels(): array
    {
        $start = (int) now()->format('n') >= 6 ? (int) now()->format('Y') : (int) now()->format('Y') - 1;

        return array_map(fn ($i) => ($start + $i) . '–' . ($start + $i + 1), range(0, 2));
    }

    public function cropName(?string $key): string
    {
        if ($key === null) {
            return __('ui.crop_unknown');
        }
        if (! isset($this->crops[$key])) {
            return __('ui.crop_other');
        }

        return $this->crops[$key]['names'][$this->locale] ?? $this->crops[$key]['names']['fr'];
    }

    /** Catalog for the client: name, family, colour token, calendar, irrigated-only. Also served by GET /api/v1/meta. */
    public function cropList(): array
    {
        $months = __('ui.months_short');
        $out = [];
        foreach ($this->crops as $key => $c) {
            $fam = $this->families[$c['family']];
            $out[$key] = [
                'name' => $this->cropName($key),
                'family' => $c['family'],
                'family_name' => $fam['names'][$this->locale],
                'color' => $fam['color'],
                'irrigated_only' => $c['irrigated_only'],
                'calendar' => $c['sowing'] ? __('ui.sow_harvest', [
                    'sow' => implode('–', array_unique([$months[$c['sowing'][0] - 1], $months[end($c['sowing']) - 1]])),
                    'harvest' => implode('–', array_unique([$months[$c['harvest'][0] - 1], $months[end($c['harvest']) - 1]])),
                ]) : null,
            ];
        }

        return $out;
    }

    private function rotation(array $t, int $rank, array $result, array $input): array
    {
        $seq = $t['sequence'];
        $info = $result['crops'];
        // Disease / pest carry-over: only where a family follows itself (last season's crop included).
        $carry = [];
        $chain = [$input['history'][0] ?? null, ...$seq];
        for ($i = 1; $i < count($chain); $i++) {
            $prev = $chain[$i - 1] !== null ? ($this->crops[$chain[$i - 1]]['family'] ?? null) : null;
            $fam = $this->crops[$chain[$i]]['family'];
            $text = $this->families[$fam]['carryover'][$this->locale] ?? '';
            if ($prev === $fam && $text !== '') {
                $carry[$fam] = $text;
            }
        }

        return [
            'rank' => $rank,
            'sequence' => $seq,
            'score' => $t['score'],
            'criteria' => $t['criteria'],
            'scenarios' => $t['scenarios'],
            'range' => [min($t['scenarios']), max($t['scenarios'])],
            'explanation' => array_values(array_filter(array_map(fn ($d) => $this->driver($d), $t['drivers']))),
            'water' => array_map(fn ($c) => $info[$c]['fallow'] ?? false ? null : (
                $input['irrigated']
                    ? __('ui.irrigation_need', ['mm' => $info[$c]['irrigation_mm']])
                    : ($info[$c]['water_total'] ? __('ui.water_seasons', ['met' => $info[$c]['water_met'], 'total' => $info[$c]['water_total']]) : null)
            ), $seq),
            'carryover' => array_values($carry),
            'confidence' => [
                'level' => $t['confidence']['level'],
                'label' => __('ui.conf_level_' . $t['confidence']['level']),
                'text' => __('ui.conf_text_' . $t['confidence']['level'], ['list' => $this->assumptionList($t['confidence']['assumptions'])]),
                'assumptions' => $t['confidence']['assumptions'],
            ],
        ];
    }

    /** "rapeseed heat threshold, pH tolerance" style list of the assumption values involved (short, readable). */
    private function assumptionList(array $paths): string
    {
        $labels = [];
        foreach ($paths as $p) {
            $parts = explode('.', $p);
            $labels[] = $parts[0] === 'rules'
                ? __('ui.asm_ph_tolerance', ['value' => $this->num($this->config['rules']['ph_tolerance']['value'], 1)])
                : $this->cropName($parts[1]) . ' : ' . __('ui.asm_' . $parts[2]);
        }

        return implode($this->locale === 'fr' ? ', ' : '، ', array_unique($labels));
    }

    private function driver(array $d): string
    {
        $crop = fn ($k) => $this->cropName($k);

        return match ($d['code']) {
            'break_cereal_nitrogen', 'break_cereal', 'break_cereal_fallow' => __('ui.drv_' . $d['code'], [
                'crop' => $crop($d['crop']), 'cereals' => __('ui.cereals_' . min(2, $d['n'])),
            ]),
            'legume_nitrogen' => $d['next'] === null
                ? __('ui.drv_legume_nitrogen_last', ['season' => $d['season'], 'crop' => $crop($d['crop'])])
                : __('ui.drv_legume_nitrogen', ['season' => $d['season'], 'crop' => $crop($d['crop']), 'next' => $crop($d['next'])]),
            'diversity' => __('ui.drv_diversity', ['families' => $d['families']]),
            'water_share' => __('ui.drv_water_share', ['crop' => $crop($d['crop']), 'mm' => $d['rain_min'], 'met' => $d['met'], 'total' => $d['total']]),
            'irrigation' => __('ui.drv_irrigation', ['crop' => $crop($d['crop']), 'mm' => $d['mm']]),
            'heat_rising' => __('ui.drv_heat_rising', ['crop' => $crop($d['crop']), 'recent' => $this->num($d['recent'], 0), 'baseline' => $this->num($d['baseline'], 0)]),
            'heat_rising_tolerant' => __('ui.drv_heat_rising_tolerant', ['slope' => $this->num($d['slope'], 1)]),
            'heat_no_clear_shift' => __('ui.drv_heat_no_clear_shift'),
            'rain_lower' => __('ui.drv_rain_lower', ['pct' => $d['pct'], 'from' => $d['from'], 'to' => $d['to']]),
            'fallow_note' => __('ui.drv_fallow_note', ['season' => $d['season']]),
            default => '',
        };
    }

    public function reason(array $r): string
    {
        $crop = isset($r['crop']) ? $this->cropName($r['crop']) : '';

        return match ($r['code']) {
            'ph' => __('ui.rsn_ph', ['crop' => $crop, 'ph' => $this->num($r['ph'], 1), 'min' => $this->num($r['min'], 1), 'max' => $this->num($r['max'], 1)]),
            'texture' => __('ui.rsn_texture', ['crop' => $crop, 'texture' => __('ui.tex_' . $r['texture'])]),
            'irrigated_only' => __('ui.rsn_irrigated_only', ['crop' => $crop]),
            'cereal_run' => __('ui.rsn_cereal_run', ['max' => $r['max']]),
            'same_legume', 'same_crop' => __('ui.rsn_' . $r['code'], ['crop' => $crop]),
            'fallow_count' => __('ui.rsn_fallow_count'),
            default => $r['code'],
        };
    }

    private function whyNot(array $whyNot, int $total): array
    {
        $out = [];
        foreach ($whyNot as $c => $w) {
            if (isset($w['excluded'])) {
                $text = implode(' ', array_unique(array_map(fn ($r) => $this->reason($r), $w['excluded'])));
            } elseif (isset($w['best'])) {
                $text = __('ui.why_best', [
                    'sequence' => implode(' → ', array_map(fn ($k) => $this->cropName($k), $w['best']['sequence'])),
                    'score' => $w['best']['score'], 'rank' => $w['best']['rank'], 'total' => $total,
                    'weakest' => mb_strtolower(__('ui.crit_' . $w['best']['weakest'])),
                ]);
            } else {
                $rules = array_map(fn ($code) => rtrim($this->reason(['code' => $code, 'crop' => $c, 'max' => $code === 'fallow_count' ? 1 : 2, 'ph' => 0, 'min' => 0, 'texture' => 'loam']), '.'), $w['rules']);
                $text = __('ui.why_rules', ['crop' => $this->cropName($c), 'rules' => implode(' ; ', $rules)]);
            }
            $out[$c] = ['name' => $this->cropName($c), 'text' => $text];
        }

        return $out;
    }

    /** The three "Your field's climate is shifting" mini cards. */
    private function climate(array $profile): array
    {
        $out = [];
        foreach (['season_rain' => 0, 'spring_heat_days' => 1, 'frost_days' => 1] as $name => $digits) {
            $p = $profile[$name] ?? null;
            if (! $p) {
                continue;
            }
            $unit = $name === 'season_rain' ? __('ui.unit_mm') : __('ui.unit_days_short');
            $out[$name] = [
                'title' => __('ui.shift_' . $name),
                'recent' => __('ui.shift_recent', ['from' => $p['recent_from'], 'to' => $p['recent_to'], 'value' => $this->num($p['recent_mean'], $digits) . ' ' . $unit]),
                'baseline' => $p['baseline_mean'] === null ? null : __('ui.shift_baseline', ['value' => $this->num($p['baseline_mean'], $digits) . ' ' . $unit]),
                'slope' => $p['slope_per_decade'],
                'trend' => __('ui.shift_trend', ['value' => $this->signed($p['slope_per_decade'], $name === 'season_rain' ? 0 : 1) . ' ' . $unit]),
                'confidence' => $p['confidence'],
                'confidence_label' => __('ui.badge_' . $p['confidence']),
                'recent_value' => $p['recent_mean'],
                'baseline_value' => $p['baseline_mean'],
            ];
        }

        return $out;
    }

    private function num(float $v, int $decimals): string
    {
        return number_format($v, $decimals, $this->locale === 'fr' ? ',' : '.', ' ');
    }

    private function signed(?float $v, int $decimals): string
    {
        if ($v === null) {
            return '–';
        }
        $s = $this->num(abs($v), $decimals);

        return (round($v, $decimals) > 0 ? '+' : (round($v, $decimals) < 0 ? '−' : '')) . $s;
    }
}
