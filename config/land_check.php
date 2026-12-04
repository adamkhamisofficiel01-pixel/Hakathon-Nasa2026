<?php

/*
 * "Land check before buying": class boundaries of the FAO-style suitability profile (S1 / S2 / S3 / N).
 *
 * Framework: FAO (1976) A Framework for Land Evaluation, FAO Soils Bulletin 32 — each land quality gets a
 * suitability class for a given use, and the overall class is set by the most limiting factor (law of the minimum).
 * Crop ranges themselves (pH, textures, rainfed minimum, heat and frost sensitivity) are NOT repeated here: they come
 * from config/crops.php and the rotation planner's hard filters, so the land check and the planner always agree.
 *
 * Every boundary has a 'source'. A boundary tagged 'assumption' is a team choice to be checked by an agronomist;
 * all of them are listed in README.md and CHANGES.md.
 */

$fao1976 = 'FAO (1976) A Framework for Land Evaluation, Soils Bulletin 32';
$fao1976Url = 'https://www.fao.org/4/x5310e/x5310e00.htm';

return [
    'framework' => ['source' => $fao1976, 'url' => $fao1976Url],

    // Class order, best to worst. The overall class of a crop is the worst of its factors.
    'classes' => ['S1', 'S2', 'S3', 'N'],

    // The reference land use of the summary: the rainfed winter cereals of the catalog (the best of them is shown).
    'reference_use' => [
        'value' => ['durum_wheat', 'soft_wheat', 'barley'],
        'source' => 'Main rainfed winter cereals of Morocco, as in the planner catalog (config/crops.php)',
    ],

    // Order used to name "the" limiting factor when several factors share the worst class (water first).
    'factor_order' => ['water_mode', 'rain', 'irrigation', 'drought', 'slope', 'texture', 'ph', 'spring_heat', 'frost', 'organic_carbon'],

    'factors' => [
        // Inside the crop's pH range → S1, or S2 within this margin of either end of the range. Outside the range
        // but within the planner's tolerance (crops.rules.ph_tolerance) → S3. Beyond → N (the planner excludes it).
        'ph' => [
            's2_margin' => ['value' => 0.3, 'source' => 'assumption', 'note' => 'pH units; the edge of an Ecocrop range is treated as less than optimal'],
        ],

        // Texture group in the crop's list → S1, otherwise N (the planner's texture hard filter).
        'texture' => [
            'source' => 'FAO Ecocrop soil texture (via config/crops.php)',
        ],

        // Organic-matter class (config/crops.php soil.organic_matter) → suitability class. Never N on its own.
        'organic_carbon' => [
            'classes' => ['value' => ['high' => 'S1', 'medium' => 'S2', 'low' => 'S3'], 'source' => 'assumption',
                'note' => 'Low organic matter lowers fertility and water holding but can be improved (residues, manure, legumes)'],
        ],

        // Rainfed: the planner's water share = % of past seasons (recent seasons weigh more) whose rain met the
        // crop's rainfed minimum. At least s1 % → S1, s2 % → S2, s3 % → S3, less → N.
        'rain' => [
            's1' => ['value' => 80, 'source' => 'assumption', 'note' => 'about 4 seasons in 5'],
            's2' => ['value' => 60, 'source' => 'assumption', 'note' => 'about 3 seasons in 5'],
            's3' => ['value' => 40, 'source' => 'assumption', 'note' => 'about 2 seasons in 5'],
        ],

        // Irrigation planned: full seasonal irrigation need of the crop (mm, median year, FAO-56 balance below; the
        // planner's rough estimate when ET0 inputs are missing). Up to s1 → S1, s2 → S2, s3 → S3, more → N.
        // Water availability itself cannot be assessed (see the groundwater warning).
        'irrigation' => [
            's1' => ['value' => 300, 'source' => 'assumption', 'note' => 'mm per season (≈ 3,000 m³/ha)'],
            's2' => ['value' => 600, 'source' => 'assumption', 'note' => 'mm per season'],
            's3' => ['value' => 900, 'source' => 'assumption', 'note' => 'mm per season'],
        ],

        // Drought frequency (rainfed only): share of seasons whose rain is below ratio × the 1991–2020 median.
        // The worse of 1991–2020 and the last 10 seasons is classified: up to s1 % → S1, s2 % → S2, s3 % → S3, more → N.
        'drought' => [
            'ratio' => ['value' => 0.75, 'source' => 'assumption', 'note' => 'definition of a drought season chosen by the team (75 % of the median)'],
            's1' => ['value' => 15, 'source' => 'assumption', 'note' => '% of seasons'],
            's2' => ['value' => 30, 'source' => 'assumption', 'note' => '% of seasons'],
            's3' => ['value' => 50, 'source' => 'assumption', 'note' => '% of seasons'],
        ],

        // Slope (%, Horn 3×3 on NASA SRTM 30 m) for mechanised annual field crops: up to s1 → S1, s2 → S2, s3 → S3,
        // steeper → N. SRTM vertical noise (a few metres) makes slopes below ~3 % indistinguishable.
        'slope' => [
            's1' => ['value' => 5, 'source' => 'assumption', 'note' => '% — normal tillage and harvesting'],
            's2' => ['value' => 10, 'source' => 'assumption', 'note' => '% — contour work advisable'],
            's3' => ['value' => 20, 'source' => 'assumption', 'note' => '% — terraces or strips; machinery difficult above'],
        ],

        // Spring heat days (≥ 32 °C, March–May): the worse of the median season and the last-10-season mean.
        // Heat-sensitive crops (planner rule heat_sensitive_up_to) use the first pair. Above s2 → S3 (never N).
        'spring_heat' => [
            'sensitive' => ['value' => ['s1' => 10, 's2' => 20], 'source' => 'assumption', 'note' => 'days per season (NASA POWER cell, about 50 km: hotter inland plains included)'],
            'tolerant' => ['value' => ['s1' => 20, 's2' => 35], 'source' => 'assumption', 'note' => 'days per season'],
        ],

        // Frost days (≤ 0 °C, December–February): same logic. Frost-tolerant crops are at worst S2.
        'frost' => [
            'sensitive' => ['value' => ['s1' => 2, 's2' => 10], 'source' => 'assumption', 'note' => 'days per season'],
            'tolerant' => ['value' => ['s1' => 15, 's2' => 1000], 'source' => 'assumption', 'note' => 'days per season'],
        ],
    ],

    // Water balance (FAO-56): ET0 × Kc − effective rain, per month of the crop season (Kc: config/crops.php).
    'water' => [
        'kc_stages' => ['value' => ['initial' => 0.15, 'development' => 0.25, 'mid' => 0.40, 'late' => 0.20], 'source' => 'assumption',
            'note' => 'Shares of the season for the FAO-56 Kc curve (Fig. 25); close to FAO-56 Table 11 lengths for Mediterranean small grains (e.g. wheat 30/140/40/30 days)'],
        'effective_rain' => ['source' => 'USDA-SCS method as used in FAO CROPWAT (Smith 1992, FAO Irrigation and Drainage Paper 46)'],
        'et0' => ['source' => 'Allen et al. (1998), FAO-56, Penman–Monteith Eq. 6 with monthly data (Example 17); Hargreaves Eq. 52 as fallback',
            'url' => 'https://www.fao.org/4/x0490e/x0490e08.htm'],
        'from_year' => ['value' => 1991, 'source' => 'Start of the WMO 1991–2020 normal, as in the trend analysis'],
        'dry_percentile' => ['value' => 80, 'source' => 'assumption',
            'note' => 'Dry year = the season whose irrigation need is exceeded in 1 season out of 5 (mirror of the 20th percentile of rain)'],
    ],

    // Heavy-rainfall exposure (NOT a flood model): days per year with daily rain ≥ mm, from NASA POWER daily data.
    'heavy_rain' => [
        'mm' => ['value' => 30, 'source' => 'assumption', 'note' => 'Threshold of the team brief; ETCCDI R20mm uses 20 mm for very heavy precipitation days'],
        'levels' => ['value' => ['low' => 1, 'moderate' => 3], 'source' => 'assumption', 'note' => 'days per year (worse of median and last-10 mean): ≤ 1 low, ≤ 3 moderate, else high'],
    ],

    // Soil erosion potential on bare soil — a qualitative INDICATOR, not a RUSLE soil-loss estimate (no cover, practice
    // or slope-length factors). Points: K class + slope + heavy-rain exposure; the sum gives low / moderate / high.
    'erosion' => [
        'k_factor' => ['source' => 'Williams (1995), EPIC soil erodibility equation (as in Neitsch et al. 2011, SWAT theory, Eq. 4:1.1.5–9, with the original 0.0256 coefficient); × 0.1317 for t·ha·h/(ha·MJ·mm)',
            'url' => 'https://swatplus.gitbook.io/io-docs/theoretical-documentation/section-4-erosion/sediment/musle/soil-erodibility-factor'],
        'k_classes' => ['value' => ['low' => 0.02, 'high' => 0.04], 'source' => 'assumption', 'note' => 't·ha·h/(ha·MJ·mm): < 0.02 low, 0.02–0.04 moderate, > 0.04 high'],
        'k_points' => ['value' => ['low' => 0, 'moderate' => 1, 'high' => 2], 'source' => 'assumption'],
        'slope_points' => ['value' => [[2, 0], [5, 1], [10, 2]], 'source' => 'assumption', 'note' => '[up to slope %, points]; steeper → 3 points'],
        'rain_points' => ['value' => ['low' => 0, 'moderate' => 1, 'high' => 2, 'na' => 1], 'source' => 'assumption', 'note' => 'heavy-rain exposure level (erosivity proxy)'],
        'levels' => ['value' => ['low' => 2, 'moderate' => 4], 'source' => 'assumption', 'note' => 'total points: ≤ 2 low, ≤ 4 moderate, else high'],
    ],

    // Active fire detections (NASA FIRMS thermal anomalies, agricultural burning included) — NOT a wildfire risk model.
    'fire' => [
        'radii_km' => ['value' => [2, 10], 'source' => 'Land-check brief: detections within 2 km and 10 km of the point'],
        'modis_min_confidence' => ['value' => 30, 'source' => 'Giglio et al., MODIS Collection 6/6.1 Active Fire Product User Guide: confidence < 30 % = low-confidence fire'],
        'levels' => ['value' => ['low' => 0, 'moderate' => 25], 'source' => 'assumption',
            'note' => '% of covered years with at least one detection within 2 km: 0 low, ≤ 25 moderate, else high'],
    ],

    // Vegetation history (optional): MODIS MOD13Q1 NDVI by growing season (Sep–Aug). A hint about past land use, not proof.
    'vegetation' => [
        'seasons' => ['value' => 10, 'source' => 'assumption', 'note' => 'last complete seasons fetched by vegetation:sync; limited by the ORNL API speed (~1 min per 10 dates)'],
        'min_valid' => ['value' => 18, 'source' => 'assumption', 'note' => 'of the 23 composites of a season, else the season is skipped'],
        'peak_min' => ['value' => 0.35, 'source' => 'assumption', 'note' => 'peak NDVI (Nov–May) of a clearly vegetated season'],
        'amplitude_min' => ['value' => 0.15, 'source' => 'assumption', 'note' => 'peak minus the Jun–Aug minimum: a growing season that ends'],
        'evergreen_min' => ['value' => 0.4, 'source' => 'assumption', 'note' => 'Jun–Aug minimum above this: green all year (trees, orchards, irrigation)'],
        'share_levels' => ['value' => ['most' => 70, 'some' => 30], 'source' => 'assumption', 'note' => '% of seasons with a clear peak'],
    ],

    // Data-confidence badge: one reason per weakness; up to high_max reasons → high, up to medium_max → medium, else low.
    'confidence' => [
        'high_max' => ['value' => 1, 'source' => 'assumption'],
        'medium_max' => ['value' => 3, 'source' => 'assumption'],
        'far_km' => ['value' => 30, 'source' => 'assumption', 'note' => 'distance from the nearest preset city'],
        'few_seasons' => ['value' => 30, 'source' => 'assumption', 'note' => 'stored growing seasons'],
        'et0_fallback_pct' => ['value' => 10, 'source' => 'assumption', 'note' => '% of months computed with Hargreaves instead of Penman–Monteith above which confidence drops'],
    ],

    'hectares' => ['min' => 0.1, 'max' => 1000],

    // Datasets listed in the "Sources and method" section of the report (license: a ui.lc_lic_* key).
    'datasets' => [
        'srtm' => ['name' => 'NASA SRTM 1 arc-second, via Open Topo Data (srtm30m)', 'url' => 'https://www.opentopodata.org/datasets/srtm/',
            'resolution' => '30 m', 'license' => 'public'],
        'firms' => ['name' => 'NASA FIRMS active fires (VIIRS S-NPP 375 m; MODIS C6.1 1 km)', 'url' => 'https://firms.modaps.eosdis.nasa.gov/download/',
            'resolution' => '375 m / 1 km', 'license' => 'public'],
        'modis_ndvi' => ['name' => 'MODIS MOD13Q1 NDVI (Terra), ORNL DAAC Land Product Subsets', 'url' => 'https://modis.ornl.gov/data/modis_webservice.html',
            'resolution' => '250 m, 16 days', 'license' => 'public'],
        'fao56' => ['name' => 'FAO-56 (Allen et al. 1998): ET0 and crop coefficients', 'url' => 'https://www.fao.org/4/x0490e/x0490e00.htm',
            'resolution' => '—', 'license' => 'fao'],
        'nasa_power' => ['name' => 'NASA POWER (AG community), MERRA-2 / CERES', 'url' => 'https://power.larc.nasa.gov/',
            'resolution' => '0.5° × 0.625° (≈ 50 km)', 'license' => 'public'],
        'soilgrids' => ['name' => 'ISRIC SoilGrids v2.0', 'url' => 'https://soilgrids.org/',
            'resolution' => '250 m', 'license' => 'ccby'],
        'ecocrop' => ['name' => 'FAO Ecocrop + FAO crop water information', 'url' => 'https://ecocrop.apps.fao.org/ecocrop/srv/en/home',
            'resolution' => '—', 'license' => 'fao'],
    ],
];
