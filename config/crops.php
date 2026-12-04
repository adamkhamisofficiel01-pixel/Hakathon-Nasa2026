<?php

/*
 * TERRA SCOPE — every agronomic number used by the app, with its source.
 *
 * Rule: each number has a 'source'. When no source could be found, the value is tagged
 * 'source' => 'assumption' and listed in the README ("Limitations") so it can be checked.
 * This is a transparent, rule-based decision aid, not a yield model and not professional advice.
 */

return [

    /*
     * Thresholds used to compute the growing-season indicators from NASA POWER daily data
     * (App\Services\SeasonIndicators).
     */
    'thresholds' => [
        'spring_heat' => [
            'value' => 32.0, 'unit' => '°C (T2M_MAX)',
            'source' => 'Porter & Gawith (1999), "Temperatures and the growth and development of wheat: a review", European Journal of Agronomy 10:23–36 — upper temperature threshold at anthesis ≈ 31 °C; rounded to 32 °C for a daily-maximum count.',
            'url' => 'https://doi.org/10.1016/S1161-0301(98)00047-1',
        ],
        'frost' => [
            'value' => 0.0, 'unit' => '°C (T2M_MIN)',
            'source' => 'ETCCDI climate-extremes index FD (frost days: daily minimum below 0 °C); counted here as ≤ 0 °C.',
            'url' => 'https://etccdi.pacificclimate.org/list_27_indices.shtml',
        ],
        'dry_day' => [
            'value' => 1.0, 'unit' => 'mm/day',
            'source' => 'ETCCDI climate-extremes index CDD (consecutive dry days: daily precipitation < 1 mm).',
            'url' => 'https://etccdi.pacificclimate.org/list_27_indices.shtml',
        ],
    ],

    /*
     * Soil rules (App\Services\SoilMath).
     */
    'soil' => [
        'organic_matter' => [
            'factor' => 1.724,
            'factor_source' => 'Van Bemmelen factor (organic matter ≈ 58 % carbon), the conventional SOC → SOM conversion; see Pribyl (2010), "A critical review of the conventional SOC to SOM conversion factor", Geoderma 156:75–83.',
            'factor_url' => 'https://doi.org/10.1016/j.geoderma.2010.02.003',
            'low_below' => 1.0,   // % organic matter
            'high_above' => 2.0,  // % organic matter
            'classes_source' => 'assumption',
            'classes_note' => 'Class limits (< 1 % low, 1–2 % medium, > 2 % high) chosen for Moroccan cropland topsoils, which are mostly below 2 % organic matter. To check against INRA Maroc / ONCA soil-test interpretation tables.',
        ],
        'texture_groups' => [
            'source' => 'assumption',
            'note' => 'FAO Ecocrop describes crop soil texture as light / medium / heavy without USDA limits. Mapping used: light = sand, loamy sand, sandy loam; heavy = sandy clay, silty clay, clay; medium = the six loam/silt classes.',
        ],
    ],

    /*
     * Rules of the rotation planner that are agronomic choices rather than measurements.
     */
    'rules' => [
        'ph_tolerance' => [
            'value' => 0.5, 'unit' => 'pH',
            'source' => 'assumption',
            'note' => 'A crop is accepted up to 0.5 pH unit outside its FAO Ecocrop absolute range: Ecocrop ranges are global, SoilGrids pH has an uncertainty of this order, and barley, oats and rapeseed are grown on Morocco’s calcareous soils above their Ecocrop maximum. A rotation that relies on this tolerance gets a "medium" confidence.',
        ],
        'max_consecutive_cereals' => ['value' => 2, 'source' => 'assumption', 'note' => 'Project rule (no more than 2 cereals in a row, counting the last crops), in line with common advice to break cereal monoculture; to check with ONCA.'],
        'max_fallows' => ['value' => 1, 'source' => 'assumption', 'note' => 'At most one fallow in 3 seasons, so a plan still produces a harvest in 2 of 3 seasons.'],
        'heat_sensitive_up_to' => ['value' => 32.0, 'unit' => '°C', 'source' => 'assumption', 'note' => 'A crop whose flowering heat threshold is ≤ 32 °C is counted as harmed by spring heat days (T2M_MAX ≥ 32 °C).'],
        'frost_sensitive_from' => ['value' => -1.0, 'unit' => '°C', 'source' => 'assumption', 'note' => 'A crop whose Ecocrop killing temperature during early growth is ≥ −1 °C is counted as frost sensitive.'],
    ],

    /*
     * Weights of the scoring method. These are DESIGN choices of the decision aid, not agronomic
     * measurements; they are explained in the README ("How the scoring works") and shown on the results page.
     */
    'scoring' => [
        'soil' => [
            'base' => 40,
            'legume' => 12,                 // per legume season (biological nitrogen fixation)
            'residue' => ['high' => 6, 'medium' => 3, 'low' => 0, 'none' => 0],
            'extra_family' => 6,            // per extra crop family in the 3 seasons
            'break_cereal' => 10,           // first season is not a cereal after a cereal
            'cover_low_om' => 8,            // fallow or forage cover on a low organic-matter soil
            'repeat_family' => -10,         // same family two seasons in a row (incl. last season)
            'repeat_species' => -10,        // same legume / oilseed / root crop twice within the 3 seasons
        ],
        'water' => [
            'recent_seasons' => 10,         // the last 10 seasons count double
            'recent_weight' => 2,
            'wetness_proxy_ratio' => 0.85,  // ≥ 85 % of the rain need counts as met if root-zone wetness ≥ its median
            'irrigation_zero_score_mm' => 1000,
        ],
        'resilience' => [
            'heat_points_per_day' => 4, 'heat_max' => 40,
            'frost_points_per_day' => 5, 'frost_max' => 20,
            'dry_points_per_pct' => 1.5, 'dry_max' => 40,
            'spell_points_per_day' => 1, 'spell_max' => 15,
            'unclear_trend_factor' => 0.5,  // a shift without statistical evidence counts half
        ],
        'stability' => [
            'water_zero_ratio' => 0.6,      // outcome 0 when rain ≤ 60 % of the crop's rainfed minimum
            'heat_loss_sensitive' => 0.02, 'heat_floor_sensitive' => 0.4,
            'heat_loss_tolerant' => 0.005, 'heat_floor_tolerant' => 0.7,
        ],
    ],

    /*
     * Crop families: rotation logic, chip colour (CSS token) and what carries over when the same family follows itself.
     */
    'families' => [
        'cereal' => [
            'color' => 'fam-cereal',
            'names' => ['fr' => 'Céréale', 'ar' => 'حبوب', 'ary' => 'زرع (حبوب)'],
            'carryover' => [
                'fr' => 'Céréale après céréale : plus de piétin, de septoriose et de mouche de Hesse, qui passent par les résidus et le sol.',
                'ar' => 'حبوب بعد حبوب: خطر أكبر لأمراض الجذور والتبقع السبتوري وذبابة هيس التي تنتقل عبر البقايا والتربة.',
                'ary' => 'زرع من بعد زرع: كيكثرو أمراض العروق، التبقيع وذبانة هيس، اللي كيبقاو فالبقايا وفالتربة.',
            ],
        ],
        'legume' => [
            'color' => 'fam-legume',
            'names' => ['fr' => 'Légumineuse', 'ar' => 'بقوليات', 'ary' => 'قطاني'],
            'carryover' => [
                'fr' => 'Légumineuse après la même légumineuse : plus d’ascochytose, de fusariose et d’orobanche, qui restent dans le sol.',
                'ar' => 'بقوليات بعد نفس البقوليات: خطر أكبر للأسكوكيتا والفيوزاريوم والهالوك التي تبقى في التربة.',
                'ary' => 'القطاني من بعد نفس القطاني: كيكثر الأسكوكيتا، الفيزاريوم والهالوك، اللي كيبقاو فالتربة.',
            ],
        ],
        'brassica' => [
            'color' => 'fam-brassica',
            'names' => ['fr' => 'Crucifère', 'ar' => 'صليبيات', 'ary' => 'صليبيات'],
            'carryover' => [
                'fr' => 'Colza après colza : plus de sclérotinia et de phoma.',
                'ar' => 'سلجم بعد سلجم: خطر أكبر لمرضي السكليروتينيا والفوما.',
                'ary' => 'الكولزا من بعد الكولزا: كيكثرو السكليروتينيا والفوما.',
            ],
        ],
        'root' => [
            'color' => 'fam-root',
            'names' => ['fr' => 'Plante sarclée', 'ar' => 'محاصيل جذرية', 'ary' => 'محاصيل ديال العروق'],
            'carryover' => [
                'fr' => 'Betterave après betterave : plus de nématodes et de cercosporiose.',
                'ar' => 'شمندر بعد شمندر: خطر أكبر للديدان الخيطية والسركوسبورا.',
                'ary' => 'الشمندر من بعد الشمندر: كيكثرو الدود ديال التربة (النيماتود) والسركوسبورا.',
            ],
        ],
        'fallow' => [
            'color' => 'fam-fallow',
            'names' => ['fr' => 'Jachère', 'ar' => 'إراحة', 'ary' => 'راحة ديال الأرض'],
            'carryover' => ['fr' => '', 'ar' => '', 'ary' => ''],
        ],
    ],

    /*
     * Crop catalog: typical Moroccan field crops (rainfed), plus three "irrigated only" crops.
     *
     * Per crop: family, species (for the "same legume" rule), names, sowing / harvest months, seasonal water need,
     * rainfed minimum (season rain), heat threshold at flowering, frost sensitivity (killing temperature in early
     * growth), tolerated pH and soil textures (Ecocrop groups), nitrogen fixation, residue level.
     * Every number has a source or the 'assumption' tag.
     *
     * Main sources:
     * - FAO Ecocrop data sheets (pH, rainfall, texture and killing-temperature ranges), read 2026-11-14.
     *   The "absolute" ranges are used as the tolerated range, the absolute minimum annual rainfall as the rainfed
     *   minimum of the Sep–May season.
     * - Brouwer & Heibloem (1986), FAO Irrigation Water Management Training Manual No. 3, Table 13: seasonal crop
     *   water needs. https://www.fao.org/4/s2022e/s2022e00.htm
     * - Porter & Gawith (1999), Eur. J. Agron. 10:23–36: wheat heat threshold at anthesis.
     * - Morrison & Stewart (2002), Crop Science 42:797–803: rapeseed (Brassica napus) heat stress at flowering.
     * - Peoples et al. (2009), Symbiosis 48:1–17: nitrogen fixation by crop legumes.
     */
    'crops' => (function () {
        $eco = fn (int $id) => "https://ecocrop.apps.fao.org/ecocrop/srv/en/dataSheet?id=$id";
        $bh = 'Brouwer & Heibloem (1986), FAO Training Manual No. 3, Table 13';
        $bhUrl = 'https://www.fao.org/4/s2022e/s2022e00.htm';
        $nfix = ['value' => true, 'source' => 'Peoples et al. (2009), Symbiosis 48:1–17', 'url' => 'https://doi.org/10.1007/BF03179980'];
        $noFix = ['value' => false, 'source' => 'Not a legume'];
        $calendar = 'assumption'; // typical Moroccan calendar; to check with ONCA crop sheets
        $residueSrc = 'assumption';
        $rainSrc = 'FAO Ecocrop, absolute minimum annual rainfall (used for the Sep–May season)';
        $phSrc = 'FAO Ecocrop, absolute soil pH range';
        $texSrc = 'FAO Ecocrop, absolute soil texture';
        $killSrc = 'FAO Ecocrop, killing temperature during early growth';
        $kcSrc = 'Allen et al. (1998), FAO-56, Table 12 (single crop coefficients)';
        $kcUrl = 'https://www.fao.org/4/x0490e/x0490e0b.htm';

        return [
            'durum_wheat' => [
                'family' => 'cereal', 'species' => 'triticum_durum',
                'names' => ['fr' => 'Blé dur', 'ar' => 'القمح الصلب', 'ary' => 'القمح الصلب'],
                'sowing' => [11, 12], 'harvest' => [6], 'calendar_source' => $calendar,
                'water_need' => ['min' => 450, 'max' => 650, 'source' => $bh, 'url' => $bhUrl],
                'kc' => ['ini' => 0.7, 'mid' => 1.15, 'end' => 0.25, 'source' => $kcSrc . ' — winter wheat, non-frozen soils; end 0.25 for a dry crop at combine harvest', 'url' => $kcUrl],
                'rainfed_min' => ['value' => 400, 'source' => $rainSrc, 'url' => $eco(10582)],
                'heat_flowering' => ['value' => 31, 'source' => 'Porter & Gawith (1999)', 'url' => 'https://doi.org/10.1016/S1161-0301(98)00047-1'],
                'frost_kill' => ['value' => 0, 'source' => 'assumption', 'note' => 'No value on the durum wheat Ecocrop sheet; bread wheat value used.'],
                'ph' => ['min' => 5.5, 'max' => 8.5, 'source' => $phSrc, 'url' => $eco(10582)],
                'textures' => ['value' => ['medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(10582)],
                'fixes_nitrogen' => $noFix, 'residue' => ['value' => 'high', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'soft_wheat' => [
                'family' => 'cereal', 'species' => 'triticum_aestivum',
                'names' => ['fr' => 'Blé tendre', 'ar' => 'القمح اللين', 'ary' => 'القمح الطري'],
                'sowing' => [11, 12], 'harvest' => [6], 'calendar_source' => $calendar,
                'water_need' => ['min' => 450, 'max' => 650, 'source' => $bh, 'url' => $bhUrl],
                'kc' => ['ini' => 0.7, 'mid' => 1.15, 'end' => 0.25, 'source' => $kcSrc . ' — winter wheat, non-frozen soils', 'url' => $kcUrl],
                'rainfed_min' => ['value' => 300, 'source' => $rainSrc, 'url' => $eco(2114)],
                'heat_flowering' => ['value' => 31, 'source' => 'Porter & Gawith (1999)', 'url' => 'https://doi.org/10.1016/S1161-0301(98)00047-1'],
                'frost_kill' => ['value' => 0, 'source' => $killSrc, 'url' => $eco(2114)],
                'ph' => ['min' => 5.5, 'max' => 8.5, 'source' => $phSrc, 'url' => $eco(2114)],
                'textures' => ['value' => ['medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(2114)],
                'fixes_nitrogen' => $noFix, 'residue' => ['value' => 'high', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'barley' => [
                'family' => 'cereal', 'species' => 'hordeum_vulgare',
                'names' => ['fr' => 'Orge', 'ar' => 'الشعير', 'ary' => 'الشعير'],
                'sowing' => [11, 12], 'harvest' => [5, 6], 'calendar_source' => $calendar,
                'water_need' => ['min' => 450, 'max' => 650, 'source' => $bh, 'url' => $bhUrl],
                'kc' => ['ini' => 0.3, 'mid' => 1.15, 'end' => 0.25, 'source' => $kcSrc, 'url' => $kcUrl],
                'rainfed_min' => ['value' => 200, 'source' => $rainSrc, 'url' => $eco(1232)],
                'heat_flowering' => ['value' => 31, 'source' => 'assumption', 'note' => 'Wheat threshold (Porter & Gawith 1999) used for barley.'],
                'frost_kill' => ['value' => 0, 'source' => $killSrc, 'url' => $eco(1232)],
                'ph' => ['min' => 6.0, 'max' => 8.0, 'source' => $phSrc, 'url' => $eco(1232)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(1232)],
                'fixes_nitrogen' => $noFix, 'residue' => ['value' => 'high', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'oats' => [
                'family' => 'cereal', 'species' => 'avena_sativa',
                'names' => ['fr' => 'Avoine', 'ar' => 'الشوفان', 'ary' => 'الخرطال'],
                'sowing' => [10, 11], 'harvest' => [5, 6], 'calendar_source' => $calendar,
                'water_need' => ['min' => 450, 'max' => 650, 'source' => $bh, 'url' => $bhUrl],
                'kc' => ['ini' => 0.3, 'mid' => 1.15, 'end' => 0.25, 'source' => $kcSrc, 'url' => $kcUrl],
                'rainfed_min' => ['value' => 250, 'source' => $rainSrc, 'url' => $eco(481)],
                'heat_flowering' => ['value' => 31, 'source' => 'assumption', 'note' => 'Wheat threshold (Porter & Gawith 1999) used for oats.'],
                'frost_kill' => ['value' => -1, 'source' => $killSrc, 'url' => $eco(481)],
                'ph' => ['min' => 4.5, 'max' => 7.5, 'source' => $phSrc, 'url' => $eco(481)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(481)],
                'fixes_nitrogen' => $noFix, 'residue' => ['value' => 'high', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'chickpea' => [
                'family' => 'legume', 'species' => 'cicer_arietinum',
                'names' => ['fr' => 'Pois chiche', 'ar' => 'الحمص', 'ary' => 'الحمص'],
                'sowing' => [1, 2, 3], 'harvest' => [6, 7], 'calendar_source' => $calendar,
                'water_need' => ['min' => 600, 'max' => 1000, 'source' => 'FAO Ecocrop, optimal annual rainfall (proxy for the water need)', 'url' => $eco(2479)],
                'kc' => ['ini' => 0.4, 'mid' => 1, 'end' => 0.35, 'source' => $kcSrc, 'url' => $kcUrl],
                'rainfed_min' => ['value' => 300, 'source' => $rainSrc, 'url' => $eco(2479)],
                'heat_flowering' => ['value' => 35, 'source' => 'assumption', 'note' => 'Literature often reports pod-set failure above ~35 °C (e.g. Devasirvatham et al. 2012); to check.'],
                'frost_kill' => ['value' => 0, 'source' => $killSrc, 'url' => $eco(2479)],
                'ph' => ['min' => 4.7, 'max' => 9.5, 'source' => $phSrc, 'url' => $eco(2479)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(2479)],
                'fixes_nitrogen' => $nfix, 'residue' => ['value' => 'low', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'lentil' => [
                'family' => 'legume', 'species' => 'lens_culinaris',
                'names' => ['fr' => 'Lentille', 'ar' => 'العدس', 'ary' => 'العدس'],
                'sowing' => [11, 12], 'harvest' => [5, 6], 'calendar_source' => $calendar,
                'water_need' => ['min' => 600, 'max' => 1000, 'source' => 'FAO Ecocrop, optimal annual rainfall (proxy for the water need)', 'url' => $eco(7209)],
                'kc' => ['ini' => 0.4, 'mid' => 1.1, 'end' => 0.3, 'source' => $kcSrc, 'url' => $kcUrl],
                'rainfed_min' => ['value' => 250, 'source' => $rainSrc, 'url' => $eco(7209)],
                'heat_flowering' => ['value' => 32, 'source' => 'assumption'],
                'frost_kill' => ['value' => 0, 'source' => 'assumption', 'note' => 'No value on the lentil Ecocrop sheet.'],
                'ph' => ['min' => 4.5, 'max' => 8.2, 'source' => $phSrc, 'url' => $eco(7209)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(7209)],
                'fixes_nitrogen' => $nfix, 'residue' => ['value' => 'low', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'faba_bean' => [
                'family' => 'legume', 'species' => 'vicia_faba',
                'names' => ['fr' => 'Fève', 'ar' => 'الفول', 'ary' => 'الفول'],
                'sowing' => [10, 11], 'harvest' => [4, 5, 6], 'calendar_source' => $calendar,
                'water_need' => ['min' => 650, 'max' => 1000, 'source' => 'FAO Ecocrop, optimal annual rainfall (proxy for the water need)', 'url' => $eco(2146)],
                'kc' => ['ini' => 0.5, 'mid' => 1.15, 'end' => 0.3, 'source' => $kcSrc . ' — dry/seed', 'url' => $kcUrl],
                'rainfed_min' => ['value' => 250, 'source' => $rainSrc, 'url' => $eco(2146)],
                'heat_flowering' => ['value' => 30, 'source' => 'assumption'],
                'frost_kill' => ['value' => 0, 'source' => 'assumption', 'note' => 'No value on the faba bean Ecocrop sheet.'],
                'ph' => ['min' => 4.5, 'max' => 8.6, 'source' => $phSrc, 'url' => $eco(2146)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(2146)],
                'fixes_nitrogen' => $nfix, 'residue' => ['value' => 'medium', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'field_pea' => [
                'family' => 'legume', 'species' => 'pisum_sativum',
                'names' => ['fr' => 'Pois', 'ar' => 'البازلاء', 'ary' => 'الجلبانة'],
                'sowing' => [11, 12], 'harvest' => [5], 'calendar_source' => $calendar,
                'water_need' => ['min' => 350, 'max' => 500, 'source' => $bh, 'url' => $bhUrl],
                'kc' => ['ini' => 0.4, 'mid' => 1.15, 'end' => 0.3, 'source' => $kcSrc . ' — dry/seed (legume group Kc ini)', 'url' => $kcUrl],
                'rainfed_min' => ['value' => 350, 'source' => $rainSrc, 'url' => $eco(1721)],
                'heat_flowering' => ['value' => 30, 'source' => 'assumption'],
                'frost_kill' => ['value' => 0, 'source' => $killSrc, 'url' => $eco(1721)],
                'ph' => ['min' => 4.5, 'max' => 8.3, 'source' => $phSrc, 'url' => $eco(1721)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(1721)],
                'fixes_nitrogen' => $nfix, 'residue' => ['value' => 'low', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'vetch_oat' => [
                'family' => 'legume', 'species' => 'vicia_sativa',
                'names' => ['fr' => 'Vesce-avoine (fourrage)', 'ar' => 'البيقية والشوفان (علف)', 'ary' => 'البيقية مع الخرطال (علف)'],
                'sowing' => [10, 11], 'harvest' => [3, 4], 'calendar_source' => $calendar,
                'water_need' => ['min' => 700, 'max' => 900, 'source' => 'FAO Ecocrop (common vetch), optimal annual rainfall (proxy for the water need)', 'url' => $eco(238003)],
                'kc' => ['ini' => 0.4, 'mid' => 1.15, 'end' => 0.9, 'source' => 'assumption', 'note' => 'No vetch row in FAO-56 Table 12: legume group Kc ini and mid; Kc end 0.9 because the forage is cut green (no dry-down).'],
                'rainfed_min' => ['value' => 350, 'source' => $rainSrc . ' — common vetch', 'url' => $eco(238003)],
                'heat_flowering' => ['value' => 30, 'source' => 'assumption', 'note' => 'Cut for hay before or at flowering; heat matters less.'],
                'frost_kill' => ['value' => -1, 'source' => $killSrc . ' — common vetch', 'url' => $eco(238003)],
                'ph' => ['min' => 4.5, 'max' => 8.2, 'source' => $phSrc . ' — common vetch (the oat companion has a narrower range)', 'url' => $eco(238003)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => $texSrc . ' — common vetch', 'url' => $eco(238003)],
                'fixes_nitrogen' => $nfix, 'residue' => ['value' => 'medium', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => true,
            ],
            'rapeseed' => [
                'family' => 'brassica', 'species' => 'brassica_napus',
                'names' => ['fr' => 'Colza', 'ar' => 'السلجم (الكولزا)', 'ary' => 'الكولزا'],
                'sowing' => [10, 11], 'harvest' => [5, 6], 'calendar_source' => $calendar,
                'water_need' => ['min' => 500, 'max' => 1000, 'source' => 'FAO Ecocrop, optimal annual rainfall (proxy for the water need)', 'url' => $eco(549)],
                'kc' => ['ini' => 0.35, 'mid' => 1.08, 'end' => 0.35, 'source' => $kcSrc . ' — canola; Kc mid = middle of the 1.0–1.15 range', 'url' => $kcUrl],
                'rainfed_min' => ['value' => 400, 'source' => $rainSrc, 'url' => $eco(549)],
                'heat_flowering' => ['value' => 29.5, 'source' => 'Morrison & Stewart (2002), Crop Science 42:797–803', 'url' => 'https://doi.org/10.2135/cropsci2002.7970'],
                'frost_kill' => ['value' => -6, 'source' => $killSrc, 'url' => $eco(549)],
                'ph' => ['min' => 5.5, 'max' => 8.0, 'source' => $phSrc, 'url' => $eco(549)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(549)],
                'fixes_nitrogen' => $noFix, 'residue' => ['value' => 'medium', 'source' => $residueSrc],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],
            'fallow' => [
                'family' => 'fallow', 'species' => 'fallow',
                'names' => ['fr' => 'Jachère', 'ar' => 'إراحة الأرض (بور)', 'ary' => 'البور (الأرض كترتاح)'],
                'sowing' => [], 'harvest' => [], 'calendar_source' => 'Not a crop',
                'water_need' => ['min' => 0, 'max' => 0, 'source' => 'Not a crop'],
                'rainfed_min' => ['value' => 0, 'source' => 'Not a crop'],
                'heat_flowering' => ['value' => null, 'source' => 'Not a crop'],
                'frost_kill' => ['value' => null, 'source' => 'Not a crop'],
                'ph' => ['min' => 0, 'max' => 14, 'source' => 'Not a crop'],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => 'Not a crop'],
                'fixes_nitrogen' => ['value' => false, 'source' => 'Not a crop'], 'residue' => ['value' => 'none', 'source' => 'Not a crop'],
                'irrigated_only' => false, 'perennial' => false, 'forage' => false,
            ],

            // Irrigated only.
            'sugar_beet' => [
                'family' => 'root', 'species' => 'beta_vulgaris',
                'names' => ['fr' => 'Betterave sucrière', 'ar' => 'الشمندر السكري', 'ary' => 'الشمندر ديال السكر'],
                'sowing' => [9, 10, 11], 'harvest' => [5, 6, 7], 'calendar_source' => $calendar,
                'water_need' => ['min' => 550, 'max' => 750, 'source' => $bh, 'url' => $bhUrl],
                'kc' => ['ini' => 0.35, 'mid' => 1.2, 'end' => 0.7, 'source' => $kcSrc, 'url' => $kcUrl],
                'rainfed_min' => ['value' => 250, 'source' => $rainSrc . ' (irrigated only in this app)', 'url' => $eco(48742)],
                'heat_flowering' => ['value' => 35, 'source' => 'assumption', 'note' => 'Harvested for the root, no grain filling; spring heat counted as tolerated.'],
                'frost_kill' => ['value' => -1, 'source' => $killSrc, 'url' => $eco(48742)],
                'ph' => ['min' => 5.5, 'max' => 8.5, 'source' => $phSrc, 'url' => $eco(48742)],
                'textures' => ['value' => ['medium', 'heavy'], 'source' => $texSrc, 'url' => $eco(48742)],
                'fixes_nitrogen' => $noFix, 'residue' => ['value' => 'low', 'source' => $residueSrc],
                'irrigated_only' => true, 'perennial' => false, 'forage' => false,
            ],
            'maize' => [
                'family' => 'cereal', 'species' => 'zea_mays',
                'names' => ['fr' => 'Maïs', 'ar' => 'الذرة', 'ary' => 'الدرة'],
                'sowing' => [3, 4], 'harvest' => [8, 9], 'calendar_source' => $calendar,
                'water_need' => ['min' => 500, 'max' => 800, 'source' => $bh, 'url' => $bhUrl],
                'kc' => ['ini' => 0.3, 'mid' => 1.2, 'end' => 0.35, 'source' => $kcSrc . ' — field maize (grain), dry at harvest', 'url' => $kcUrl],
                'rainfed_min' => ['value' => 400, 'source' => $rainSrc . ' (irrigated only in this app)', 'url' => $eco(2175)],
                'heat_flowering' => ['value' => 35, 'source' => 'assumption', 'note' => 'Summer crop: flowers in July, after the March–May window.'],
                'frost_kill' => ['value' => 0, 'source' => 'assumption', 'note' => 'No value on the maize Ecocrop sheet.'],
                'ph' => ['min' => 4.5, 'max' => 8.5, 'source' => $phSrc, 'url' => $eco(2175)],
                'textures' => ['value' => ['light', 'medium', 'heavy'], 'source' => 'assumption', 'note' => 'The maize Ecocrop sheet has no texture entry.'],
                'fixes_nitrogen' => $noFix, 'residue' => ['value' => 'high', 'source' => $residueSrc],
                'irrigated_only' => true, 'perennial' => false, 'forage' => false,
            ],
            'alfalfa' => [
                'family' => 'legume', 'species' => 'medicago_sativa',
                'names' => ['fr' => 'Luzerne', 'ar' => 'الفصة (البرسيم الحجازي)', 'ary' => 'الفصة'],
                'sowing' => [10, 11], 'harvest' => [3, 4, 5, 6, 7, 8, 9], 'calendar_source' => $calendar,
                'water_need' => ['min' => 800, 'max' => 1600, 'source' => $bh, 'url' => $bhUrl],
                'kc' => ['ini' => 0.4, 'mid' => 0.95, 'end' => 0.9, 'source' => $kcSrc . ' — hay, averaged cutting effects', 'url' => $kcUrl],
                'rainfed_min' => ['value' => 350, 'source' => $rainSrc . ' (irrigated only in this app)', 'url' => $eco(1428)],
                'heat_flowering' => ['value' => 40, 'source' => 'assumption', 'note' => 'Cut for forage; spring heat counted as tolerated.'],
                'frost_kill' => ['value' => 0, 'source' => $killSrc, 'url' => $eco(1428)],
                'ph' => ['min' => 4.3, 'max' => 8.7, 'source' => $phSrc, 'url' => $eco(1428)],
                'textures' => ['value' => ['light', 'medium'], 'source' => $texSrc, 'url' => $eco(1428)],
                'fixes_nitrogen' => $nfix, 'residue' => ['value' => 'medium', 'source' => $residueSrc],
                'irrigated_only' => true, 'perennial' => true, 'forage' => true,
            ],
        ];
    })(),

];
