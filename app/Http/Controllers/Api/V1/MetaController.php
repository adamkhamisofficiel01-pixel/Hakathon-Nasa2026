<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ApiLocale;
use App\Services\FieldLocator;
use App\Services\PlanPresenter;
use App\Services\SoilMath;
use App\Services\TrendAnalyzer;

/**
 * GET /api/v1/meta : everything a client needs to build the planner and climate forms, with no hard-coded copies
 * of backend constants: soil textures, organic-matter classes, Morocco bounds and grid step, default weights,
 * the crop catalogue (localized), the trend baseline, the supported languages and the interface labels already
 * translated in lang/{fr,ar,ary}/ui.php (the same wording as the Blade pages).
 */
class MetaController extends Controller
{
    /** ui.php key prefixes the React planner and climate pages use (labels only, no long Blade-only texts). */
    private const LABEL_PREFIXES = [
        'app_', 'step', 'pick_', 'use_location', 'locating', 'geo_error', 'field_', 'soil_', 'texture', 'tex_',
        'ph', 'organic_matter', 'om_', 'lab_', 'from_', 'soilgrids_', 'last_crop', 'before_crop', 'crop_',
        'water_', 'rainfed', 'irrigated', 'priorities', 'prio_', 'plan_btn', 'planning', 'results_', 'season_label',
        'score', 'out_of', 'rank', 'crit_', 'conf_', 'badge_', 'err_', 'caveat', 'disclaimer', 'trend_', 'tab_',
        'anomaly_', 'series_title', 'legend_', 'unit_', 'method_', 'period_label', 'p_label', 'farm_', 'ind_',
        'recent_mean', 'per_decade', 'days_per_decade', 'map_', 'climate_', 'planner_', 'source', 'updated',
        'scn_', 'confidence', 'why', 'rejected', 'shift_', 'used_', 'share', 'print', 'carryover', 'irrigation_',
        'loading', 'city', 'next', 'back', 'or', 'sources_', 'months_short', 'point_name', 'home_', 'built_for',
        // Land check report (same wording as land-check.blade.php, decision D6a)
        'lc_', 'texgrp_', 'copied',
    ];

    public function __invoke()
    {
        $crops = config('crops');
        $om = $crops['soil']['organic_matter'];
        $presenter = new PlanPresenter($crops);

        return response()->json([
            'locale' => app()->getLocale(),
            'locales' => config('nasa.locales'),
            'locale_fallbacks' => ApiLocale::FALLBACKS,
            'textures' => array_map(fn ($t) => ['key' => $t, 'group' => SoilMath::textureGroup($t), 'label' => __('ui.tex_' . $t)], SoilMath::TEXTURES),
            'organic_matter' => [
                'classes' => array_map(fn ($c) => ['key' => $c, 'label' => __('ui.om_' . $c)], ['low', 'medium', 'high']),
                'low_below_pct' => $om['low_below'],
                'high_above_pct' => $om['high_above'],
            ],
            'ph' => ['min' => 3, 'max' => 11],
            'om_pct' => ['min' => 0, 'max' => 20],
            'weights' => ['default' => 50, 'min' => 0, 'max' => 100, 'keys' => ['soil', 'water', 'stability']],
            'bounds' => FieldLocator::BOUNDS,
            'grid' => ['lat_step' => FieldLocator::LAT_STEP, 'lon_step' => FieldLocator::LON_STEP],
            'hectares' => config('land_check.hectares'),
            // The land check's "Sources and method" table, as the Blade report shows it (config/land_check.php).
            'land_check' => [
                'datasets' => collect(config('land_check.datasets'))
                    ->map(fn ($d, $key) => ['key' => $key] + array_intersect_key($d, array_flip(['name', 'url', 'resolution', 'license'])))
                    ->values(),
                'framework_url' => config('land_check.framework.url'),
            ],
            'baseline' => ['from' => TrendAnalyzer::BASELINE_FROM, 'to' => TrendAnalyzer::BASELINE_TO],
            'seasons' => $presenter->seasonLabels(),
            'crops' => $presenter->cropList(),
            'labels' => $this->labels(),
        ]);
    }

    /** Interface labels in the current language (Laravel ":placeholder" syntax kept for the client to fill). */
    private function labels(): array
    {
        $all = trans('ui');
        if (! is_array($all)) {
            return [];
        }

        return array_filter($all, function ($value, $key) {
            foreach (self::LABEL_PREFIXES as $prefix) {
                if (str_starts_with($key, $prefix)) {
                    return true;
                }
            }

            return false;
        }, ARRAY_FILTER_USE_BOTH);
    }
}
