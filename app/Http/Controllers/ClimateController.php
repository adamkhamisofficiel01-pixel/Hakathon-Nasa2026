<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Services\FarmIndicators;
use App\Services\NasaPowerService;
use App\Services\TrendAnalyzer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ClimateController extends Controller
{
    private const SOURCE = 'NASA POWER – T2M, PRECTOTCORR';

    /** GET /api/trend?city_id= : full-record trend (Sen's slope + Mann–Kendall) for temperature and rainfall. */
    public function trend(Request $request, NasaPowerService $power, TrendAnalyzer $analyzer)
    {
        $v = $request->validate(['city_id' => 'required|integer|exists:cities,id']);
        $city = City::findOrFail($v['city_id']);

        try {
            $series = $power->series($city);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => __('ui.err_api')], 502);
        }

        if (count($series['temperature']) < 10) {
            return response()->json(['message' => __('ui.err_api')], 502);
        }

        $temp = $analyzer->analyze($series['temperature']);
        $rain = $analyzer->analyze($series['precipitation']);
        $indicators = $this->farmIndicators($city, $series, $power, $analyzer);

        return response()->json([
            'city'     => ['id' => $city->id, 'name' => $city->display_name],
            'period'   => ['from' => $series['from'], 'to' => $series['to']],
            'baseline' => ['from' => TrendAnalyzer::BASELINE_FROM, 'to' => TrendAnalyzer::BASELINE_TO],
            'temperature'   => $this->present($temp, $series['temperature'], '°C', 2)
                + ['sentence' => $this->tempSentence($city->display_name, $series['from'], $temp)],
            'precipitation' => $this->present($rain, $series['precipitation'], 'mm', 0)
                + ['sentence' => $this->rainSentence($city->display_name, $series['from'], $rain)],
            'indicators' => $indicators,
            'caveat'   => __('ui.trend_caveat'),
            'source'   => self::SOURCE . ($indicators ? ' (' . __('ui.src_monthly') . '); T2M_MAX, PRECTOTCORR (' . __('ui.src_daily') . ')' : ''),
            'updated'  => $series['updated'],
        ]);
    }

    /**
     * GET /api/trends/map : temperature and rainfall trend of every city, from the database only
     * (NASA is never called here), cached 24 h and cleared by climate:sync.
     */
    public function map(NasaPowerService $power, TrendAnalyzer $analyzer)
    {
        $cities = Cache::remember(NasaPowerService::MAP_KEY, config('nasa.cache_climate'), function () use ($power, $analyzer) {
            $out = [];
            foreach (City::where('is_preset', true)->orderBy('name')->get() as $city) { // the trend map shows preset cities only
                $s = $power->series($city, false);
                $hasData = count($s['temperature']) >= 10;
                $t = $hasData ? $analyzer->analyze($s['temperature']) : null;
                $r = $hasData ? $analyzer->analyze($s['precipitation']) : null;

                $out[] = [
                    'id' => $city->id, 'name' => $city->name, 'name_ar' => $city->name_ar, 'region' => $city->region,
                    'lat' => (float) $city->latitude, 'lon' => (float) $city->longitude,
                    'period' => $hasData ? ['from' => $s['from'], 'to' => $s['to']] : null,
                    'temperature' => $t ? [
                        'slope_per_decade' => round($t['slope_per_decade'], 2),
                        'p_value' => round($t['p_value'], 4),
                        'confidence' => $t['confidence'],
                    ] : null,
                    'precipitation' => $r ? [
                        'pct_per_decade' => $r['pct_per_decade'] === null ? null : round($r['pct_per_decade'], 1),
                        'slope_per_decade' => round($r['slope_per_decade'], 0),
                        'p_value' => round($r['p_value'], 4),
                        'confidence' => $r['confidence'],
                    ] : null,
                ];
            }

            return $out;
        });

        // The cache is shared by every language: pick the displayed name afterwards.
        $arabic = in_array(app()->getLocale(), ['ar', 'ary'], true);
        $cities = array_map(function ($c) use ($arabic) {
            $c['name'] = $arabic && $c['name_ar'] ? $c['name_ar'] : $c['name'];
            unset($c['name_ar']);

            return $c;
        }, $cities);

        return response()->json([
            'cities' => $cities,
            'source' => self::SOURCE,
        ]);
    }

    /** Hot days, dry days and longest dry spell trends (null if the city's daily data was never synced). */
    private function farmIndicators(City $city, array $series, NasaPowerService $power, TrendAnalyzer $analyzer): ?array
    {
        $all = $power->indicators($city, $series['to']);
        $out = [];

        foreach (FarmIndicators::NAMES as $name) {
            $values = $all[$name] ?? [];
            if (count($values) < 10) {
                continue;
            }
            $r = $analyzer->analyze($values);
            $recent = array_slice($values, -10, null, true);

            $out[$name] = $this->present($r, $values, 'days', 0) + [
                'recent_mean' => round(array_sum($recent) / count($recent), 0),
                'recent_from' => array_key_first($recent),
                'recent_to'   => array_key_last($recent),
                'sentence'    => $this->indicatorSentence($name, $city->display_name, $series['from'], $r),
            ];
        }

        return $out ?: null;
    }

    private function indicatorSentence(string $name, string $city, int $from, array $r): string
    {
        $d = (float) $r['slope_per_decade'];
        $dir = abs($d) < 0.5 ? 'flat' : ($d > 0 ? 'up' : 'down');

        return __("ui.ind_{$name}_{$dir}", ['city' => $city, 'from' => $from, 'value' => $this->num(abs($d), abs($d) < 10 ? 1 : 0)])
            . ' ' . __('ui.conf_' . $r['confidence']);
    }


    /** Shape one analysed series for the API (rounded for display; raw precision is not meaningful). */
    private function present(array $r, array $series, string $unit, int $decimals): array
    {
        $points = fn (array $s, int $d) => array_map(
            fn ($y, $val) => ['year' => (int) $y, 'value' => round($val, $d)],
            array_keys($s), $s
        );

        return [
            'unit'             => $unit,
            'series'           => $points($series, $decimals),
            'anomalies'        => $points($r['anomalies'], 2),
            'baseline_mean'    => $r['baseline_mean'] === null ? null : round($r['baseline_mean'], 2),
            'slope_per_year'   => $r['slope_per_year'],
            'intercept'        => $r['intercept'],
            'slope_per_decade' => $r['slope_per_decade'] === null ? null : round($r['slope_per_decade'], 2),
            'pct_per_decade'   => $r['pct_per_decade'] === null ? null : round($r['pct_per_decade'], 1),
            'p_value'          => $r['p_value'] === null ? null : round($r['p_value'], 4),
            'mk_z'             => round($r['mk_z'], 3),
            'confidence'       => $r['confidence'],
            'confidence_label' => __('ui.badge_' . $r['confidence']),
        ];
    }

    private function tempSentence(string $city, int $from, array $r): string
    {
        $d = $r['slope_per_decade'];
        $key = abs($d) < 0.05 ? 'trend_temp_flat' : ($d > 0 ? 'trend_temp_up' : 'trend_temp_down');

        return __("ui.$key", ['city' => $city, 'from' => $from, 'value' => $this->num(abs($d), 1)])
            . ' ' . __('ui.conf_' . $r['confidence']);
    }

    private function rainSentence(string $city, int $from, array $r): string
    {
        $pct = $r['pct_per_decade'];
        $key = ($pct === null || abs($pct) < 1) ? 'trend_rain_flat' : ($pct > 0 ? 'trend_rain_up' : 'trend_rain_down');

        return __("ui.$key", [
            'city' => $city, 'from' => $from,
            'pct' => $this->num(abs((float) $pct), 0), 'mm' => $this->num(abs($r['slope_per_decade']), 0),
        ]) . ' ' . __('ui.conf_' . $r['confidence']);
    }

    /** Locale-aware number: decimal comma in French. */
    private function num(float $v, int $decimals): string
    {
        return number_format($v, $decimals, app()->getLocale() === 'fr' ? ',' : '.', ' ');
    }

}
