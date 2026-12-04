<?php

namespace App\Services;

/**
 * "Land check before buying": an agricultural screening of one location, built ONLY from the outputs of the
 * existing services (season profile, annual temperature trend, SoilGrids soil, two runs of the rotation planner).
 * Pure: no database, no HTTP, no translation. The controller gathers the inputs; the view turns codes into text.
 *
 * Method: FAO (1976) suitability classes S1 / S2 / S3 / N per factor and per crop, using the crop ranges of
 * config/crops.php and the planner's hard filters; the overall class of a crop is its worst factor (law of the
 * minimum). Class boundaries are in config/land_check.php, each with a source or the 'assumption' tag.
 */
class LandCheckService
{
    private array $lc;
    private array $crops;
    private array $classes;

    public function __construct(array $landCheckConfig, private array $cropConfig)
    {
        $this->lc = $landCheckConfig;
        $this->crops = $cropConfig['crops'];
        $this->classes = $landCheckConfig['classes'];
    }

    /**
     * @param  array  $in  [
     *     'soil' => SoilGridsService::present()|null,
     *     'profile' => NasaPowerService::seasonProfile()|[] (empty when climate is not available),
     *     'temperature' => ['analysis' => TrendAnalyzer::analyze(), 'series' => [year => °C]]|null,
     *     'plans' => ['rainfed' => RotationPlanner::plan(), 'irrigated' => RotationPlanner::plan()]|null,
     *     'irrigated' => bool, 'hectares' => float,
     *     'location' => ['is_preset' => bool, 'distance_km' => float|null],
     *     'missing' => list of sources not assessed (e.g. 'terrain', 'fire'),
     *     'water_inputs' => NasaPowerService::waterInputs()|null, 'lat' => float|null (for ET0),
     *     'heavy_rain' => [year => days with rain ≥ land_check.heavy_rain.mm],
     *     'terrain' => TerrainService::present()|null,
     *     'fire' => FireHistoryService::around()|null (null when no FIRMS file was imported),
     *     'vegetation' => VegetationService::stored()|null (optional; never lowers the confidence badge),
     * ]
     */
    public function report(array $in): array
    {
        $in += ['soil' => null, 'profile' => [], 'temperature' => null, 'plans' => null, 'irrigated' => false,
            'hectares' => 1.0, 'location' => ['is_preset' => true, 'distance_km' => null], 'missing' => [],
            'water_inputs' => null, 'lat' => null, 'heavy_rain' => [], 'terrain' => null, 'fire' => null, 'vegetation' => null];
        $this->terrain = $in['terrain'];
        $profile = $in['profile'];
        $mode = $in['irrigated'] ? 'irrigated' : 'rainfed';
        $this->used = [];

        $irrigation = ($in['water_inputs'] && $in['lat'] !== null)
            ? $this->irrigation($in['water_inputs'], (float) $in['lat'], (float) $in['hectares']) : null;
        $this->needs = array_map(fn ($c) => $c['median_raw'], $irrigation['crops'] ?? []);

        $drought = isset($profile['season_rain']['series']) ? $this->droughtFrequency($profile['season_rain']['series']) : null;
        $cropRows = $in['plans'] ? $this->cropRows($in['plans'], $in['soil'], $profile, $drought) : [];
        $summary = $this->summary($cropRows, $mode, $in['plans'][$mode] ?? null);

        $heavy = $this->heavyRain($in['heavy_rain']);
        $soilSection = $this->soilSection($in['soil']);

        $report = [
            'mode' => $mode,
            'hectares' => round((float) $in['hectares'], 2),
            'summary' => $summary,
            'soil' => $soilSection,
            'terrain' => $in['terrain'] ? $in['terrain'] + ['class' => $this->ladder((float) $in['terrain']['slope_pct'], 'slope', false)] : null,
            'fire' => $this->fireSection($in['fire']),
            'vegetation' => $this->vegetationSection($in['vegetation']),
            'erosion' => $this->erosion($soilSection['k_factor'] ?? null, $in['terrain'], $heavy['level'] ?? null),
            'climate' => $this->climateSection($profile, $in['temperature']),
            'water' => [
                'drought' => $drought,
                'wetness' => $this->indicator($profile['season_gwetroot'] ?? null),
                'irrigation' => $irrigation,
                'heavy_rain' => $heavy,
            ],
            'crops' => $cropRows,
            'rotations' => array_map(fn ($t) => [
                'sequence' => $t['sequence'],
                'score' => $t['score'],
                'confidence' => $t['confidence']['level'] ?? null,
            ], $in['plans'][$mode]['top'] ?? []),
            'not_assessed' => array_values(array_unique(array_merge(
                $in['terrain'] ? [] : ['terrain'],
                $in['fire'] ? [] : ['fire'],
                $in['missing'],
                $in['soil'] ? [] : ['soil'],
                $profile ? [] : ['climate'],
                $irrigation ? [] : ['irrigation'],
            ))),
        ];

        $report['summary']['confidence'] = $this->confidence($in, $report);
        $report['assumptions'] = array_values(array_unique($this->used));

        return $report;
    }

    /** Config paths of the 'assumption' boundaries actually used in this report. */
    private array $used = [];

    /** Terrain of this report (TerrainService::present()) or null. */
    private ?array $terrain = null;

    /** Median-year irrigation need per crop (mm, unrounded) from the FAO-56 water balance of this report. */
    private array $needs = [];

    // ------------------------------------------------------------------ classes

    /** Worst class of a list (law of the minimum); null entries (not assessed) are ignored. */
    public function worst(array $classes): ?string
    {
        $idx = array_filter(array_map(fn ($c) => $c === null ? null : array_search($c, $this->classes, true), $classes),
            fn ($i) => $i !== null && $i !== false);

        return $idx ? $this->classes[max($idx)] : null;
    }

    /** The factor that sets the worst class (ties broken by config factor_order); null if all factors are S1. */
    public function limiting(array $factors): ?string
    {
        $worst = $this->worst($factors);
        if ($worst === null || $worst === 'S1') {
            return null;
        }
        foreach ($this->lc['factor_order'] as $f) {
            if (($factors[$f] ?? null) === $worst) {
                return $f;
            }
        }

        return array_search($worst, $factors, true) ?: null;
    }

    /**
     * Factor classes of one crop in one water mode.
     *
     * @param  array  $facts  the planner's per-crop output (plan()['crops'][key]) for this mode
     */
    public function classifyCrop(string $key, array $facts, ?array $soil, array $profile, ?array $drought, bool $irrigated): array
    {
        $crop = $this->crops[$key];
        $excluded = array_column($facts['excluded'] ?? [], 'code');
        $f = [];

        if (in_array('irrigated_only', $excluded, true)) {
            $f['water_mode'] = 'N';
        }

        // Soil
        if ($soil) {
            $f['texture'] = in_array('texture', $excluded, true) ? 'N' : 'S1';
            $f['ph'] = $soil['ph'] === null ? null : $this->phClass((float) $soil['ph'], $crop['ph'], in_array('ph', $excluded, true));
            $f['organic_carbon'] = $soil['organic_matter'] === null ? null : $this->omClass($soil['organic_matter']);
        }

        // Water
        if ($irrigated) {
            // FAO-56 need (Kc × ET0 − effective rain) when the water balance is available, else the planner's estimate.
            $need = $this->needs[$key] ?? $facts['irrigation_mm'];
            $f['irrigation'] = $need === null ? null : $this->ladder((float) $need, 'irrigation', false);
        } else {
            $f['rain'] = $facts['water_share'] === null ? null : $this->ladder((float) $facts['water_share'], 'rain', true);
            $f['drought'] = $drought['class'] ?? null;
        }

        // Terrain (same for every crop)
        if ($this->terrain) {
            $f['slope'] = $this->ladder((float) $this->terrain['slope_pct'], 'slope', false);
        }

        // Climate
        $f['spring_heat'] = $this->heatClass($profile['spring_heat_days'] ?? null, 'spring_heat', (bool) ($facts['heat_sensitive'] ?? false));
        $f['frost'] = $this->heatClass($profile['frost_days'] ?? null, 'frost', (bool) ($facts['frost_sensitive'] ?? false));

        return $f;
    }

    public function phClass(float $ph, array $range, bool $excludedByPlanner): string
    {
        if ($excludedByPlanner) {
            return 'N';
        }
        if ($ph < $range['min'] || $ph > $range['max']) {
            return 'S3'; // accepted by the planner thanks to its pH tolerance
        }
        $m = $this->get('factors.ph.s2_margin');

        return ($ph < $range['min'] + $m || $ph > $range['max'] - $m) ? 'S2' : 'S1';
    }

    public function omClass(string $omClass): string
    {
        return $this->get('factors.organic_carbon.classes')[$omClass] ?? 'S2';
    }

    /** S1/S2/S3/N from three boundaries s1 > s2 > s3 (higher is better) or s1 < s2 < s3 (lower is better). */
    public function ladder(float $v, string $factor, bool $higherIsBetter): string
    {
        foreach (['s1' => 'S1', 's2' => 'S2', 's3' => 'S3'] as $k => $class) {
            $b = $this->get("factors.$factor.$k");
            if ($higherIsBetter ? $v >= $b : $v <= $b) {
                return $class;
            }
        }

        return 'N';
    }

    /** Spring heat / frost days: the worse of the median season and the last-10-season mean. Never N. */
    private function heatClass(?array $ind, string $factor, bool $sensitive): ?string
    {
        if (! $ind) {
            return null;
        }
        $days = max((float) $ind['median'], (float) $ind['recent_mean']);
        $b = $this->get("factors.$factor." . ($sensitive ? 'sensitive' : 'tolerant'));

        return $days <= $b['s1'] ? 'S1' : ($days <= $b['s2'] ? 'S2' : 'S3');
    }

    // ------------------------------------------------------------------ sections

    /**
     * Drought frequency: share of seasons whose rain is below ratio × the 1991–2020 median, for 1991–2020 and for
     * the last 10 seasons. The class uses the worse of the two (rainfed farming feels the recent climate).
     *
     * @param  array<int, float>  $series  [harvest year => season rain mm]
     */
    public function droughtFrequency(array $series): ?array
    {
        ksort($series);
        $base = array_filter($series, fn ($y) => $y >= TrendAnalyzer::BASELINE_FROM && $y <= TrendAnalyzer::BASELINE_TO, ARRAY_FILTER_USE_KEY);
        if (count($base) < 10 || count($series) < 10) {
            return null;
        }
        $ratio = $this->get('factors.drought.ratio');
        $median = SeasonIndicators::percentile(array_values($base), 50);
        $limit = $ratio * $median;
        $recent = array_slice($series, -10, null, true);
        $share = fn (array $s) => round(100 * count(array_filter($s, fn ($v) => $v < $limit)) / count($s), 1);

        $out = [
            'ratio' => $ratio,
            'median_mm' => round($median),
            'threshold_mm' => round($limit),
            'baseline_pct' => $share($base),
            'baseline_n' => count($base),
            'recent_pct' => $share($recent),
            'recent_from' => array_key_first($recent),
            'recent_to' => array_key_last($recent),
            'drought_years' => array_keys(array_filter($recent, fn ($v) => $v < $limit)),
        ];
        $out['class'] = $this->ladder(max($out['baseline_pct'], $out['recent_pct']), 'drought', false);

        return $out;
    }

    // ------------------------------------------------------------------ water (FAO-56)

    /**
     * Monthly reference evapotranspiration (mm/month) from the stored monthly inputs: Penman–Monteith when RH2M,
     * WS2M, ALLSKY_SFC_SW_DWN and the cell elevation are present, Hargreaves (Tmax, Tmin, latitude) otherwise.
     *
     * @return array{et0: array<string, float>, hargreaves: int, total: int}  et0 = ['YYYYMM' => mm/month]
     */
    public function et0Series(array $monthly, float $lat, ?float $z, int $fromYear = 0): array
    {
        $tx = $monthly['T2M_MAX_AVG'] ?? [];
        $tn = $monthly['T2M_MIN_AVG'] ?? [];
        $out = [];
        $hg = 0;
        foreach ($tx as $ym => $tmax) {
            $ym = (string) $ym;
            if (! isset($tn[$ym])) {
                continue;
            }
            $tmin = $tn[$ym];
            $year = (int) substr($ym, 0, 4);
            if ($year < $fromYear) {
                continue;
            }
            $m = (int) substr($ym, 4, 2);
            $prev = $m === 1 ? sprintf('%d12', $year - 1) : sprintf('%d%02d', $year, $m - 1);
            $tPrev = isset($tx[$prev], $tn[$prev]) ? ($tx[$prev] + $tn[$prev]) / 2 : null;
            $rh = $monthly['RH2M'][$ym] ?? null;
            $u2 = $monthly['WS2M'][$ym] ?? null;
            $rs = $monthly['ALLSKY_SFC_SW_DWN'][$ym] ?? null;

            if ($rh !== null && $u2 !== null && $rs !== null && $z !== null) {
                $day = Evapotranspiration::penmanMonteith($tmax, $tmin, $rh, $rs, $u2, $lat, $z, $m, $tPrev);
            } else {
                $day = Evapotranspiration::hargreaves($tmax, $tmin, $lat, Evapotranspiration::midMonthDoy($m));
                $hg++;
            }
            $out[$ym] = $day * cal_days_in_month(CAL_GREGORIAN, $m, $year);
        }

        return ['et0' => $out, 'hargreaves' => $hg, 'total' => count($out)];
    }

    /**
     * Months of a crop's season as [month, year offset from the harvest year]: from the middle sowing month to the
     * middle harvest month of the catalog calendar (12 months for a perennial).
     *
     * @return list<array{0: int, 1: int}>
     */
    public function seasonMonths(array $crop): array
    {
        $sow = $crop['sowing'][intdiv(count($crop['sowing']), 2)] ?? null;
        $harvest = $crop['harvest'][intdiv(count($crop['harvest']), 2)] ?? null;
        if ($sow === null || $harvest === null) {
            return [];
        }
        $length = ! empty($crop['perennial']) ? 12 : (($harvest - $sow + 12) % 12) + 1;
        $months = [];
        for ($i = $length - 1; $i >= 0; $i--) {
            $m = $harvest - $i;
            $months[] = [(($m - 1) % 12 + 12) % 12 + 1, $m < 1 ? -1 : 0];
        }

        return $months;
    }

    /**
     * Seasonal irrigation need of every crop: Σ max(0, Kc × ET0 − effective rain), for each season since
     * water.from_year. The median season and a dry season (the need's dry_percentile) are reported, rounded to
     * 10 mm, and in m³ for the area (mm × 10 × ha, 2 significant digits). Null when no season can be computed.
     */
    public function irrigation(array $inputs, float $lat, float $hectares): ?array
    {
        $from = $this->get('water.from_year');
        $balance = $this->et0Series($inputs['monthly'], $lat, $inputs['elevation'] ?? null, $from - 1);
        $et0 = $balance['et0'];
        $rain = $inputs['monthly']['PRECTOTCORR'] ?? [];
        if (! $et0 || ! $rain) {
            return null;
        }
        $stages = $this->get('water.kc_stages');
        $dryPct = $this->get('water.dry_percentile');
        $years = array_values(array_unique(array_map(fn ($ym) => (int) substr((string) $ym, 0, 4), array_keys($et0))));

        $crops = [];
        foreach ($this->crops as $key => $crop) {
            if (empty($crop['kc']) || $crop['family'] === 'fallow') {
                continue;
            }
            $months = $this->seasonMonths($crop);
            $n = count($months);
            if ($n === 0) {
                continue;
            }
            // A perennial (alfalfa) is an established stand: Kc mid all year, no sowing curve.
            $kc = ! empty($crop['perennial'])
                ? array_fill(0, $n, $crop['kc']['mid'])
                : array_map(fn ($i) => Evapotranspiration::kc($crop['kc'], $i, $n, $stages), range(0, $n - 1));

            $needs = [];
            foreach ($years as $y) {
                if ($y < $from) {
                    continue;
                }
                $e = $r = [];
                foreach ($months as [$m, $offset]) {
                    $ym = sprintf('%d%02d', $y + $offset, $m);
                    if (! isset($et0[$ym], $rain[$ym])) {
                        continue 2;
                    }
                    $e[] = $et0[$ym];
                    $r[] = $rain[$ym];
                }
                $needs[$y] = Evapotranspiration::irrigationNeed($e, $r, $kc);
            }
            if (count($needs) < 5) {
                continue;
            }
            if (($crop['kc']['source'] ?? null) === 'assumption') {
                $this->used[] = "crops.crops.$key.kc";
            }
            $median = SeasonIndicators::percentile(array_values($needs), 50);
            $dry = SeasonIndicators::percentile(array_values($needs), $dryPct);
            $crops[$key] = [
                'median_raw' => round($median, 1),
                'median_mm' => (int) round($median, -1),
                'dry_mm' => (int) round($dry, -1),
                'm3_median' => $this->sig2(Evapotranspiration::cubicMetres($median, $hectares)),
                'm3_dry' => $this->sig2(Evapotranspiration::cubicMetres($dry, $hectares)),
                'seasons' => count($needs),
                'from' => array_key_first($needs),
                'to' => array_key_last($needs),
                'months' => array_column($months, 0),
            ];
        }
        if (! $crops) {
            return null;
        }

        // Annual ET0 of complete years (median), for context.
        $annual = [];
        foreach ($years as $y) {
            $vals = array_filter($et0, fn ($ym) => (int) substr((string) $ym, 0, 4) === $y, ARRAY_FILTER_USE_KEY);
            if (count($vals) === 12 && $y >= $from) {
                $annual[] = array_sum($vals);
            }
        }

        return [
            'crops' => $crops,
            'method' => $balance['hargreaves'] === 0 ? 'penman_monteith' : ($balance['hargreaves'] === $balance['total'] ? 'hargreaves' : 'mixed'),
            'hargreaves_pct' => (int) round(100 * $balance['hargreaves'] / max(1, $balance['total'])),
            'et0_annual_mm' => $annual ? (int) round(SeasonIndicators::percentile($annual, 50), -1) : null,
            'dry_percentile' => $dryPct,
        ];
    }

    /** Heavy-rain days per year (≥ heavy_rain.mm): median, last-10 mean, trend and an exposure level. */
    public function heavyRain(array $series): ?array
    {
        ksort($series);
        if (count($series) < 10) {
            return null;
        }
        $mm = $this->get('heavy_rain.mm');
        $levels = $this->get('heavy_rain.levels');
        $a = (new TrendAnalyzer)->analyze($series);
        $recent = array_slice($series, -10, null, true);
        $median = SeasonIndicators::percentile(array_values($series), 50);
        $recentMean = array_sum($recent) / count($recent);
        $worst = max($median, $recentMean);

        return [
            'mm' => $mm,
            'median' => round($median, 1),
            'recent_mean' => round($recentMean, 1),
            'recent_from' => array_key_first($recent),
            'recent_to' => array_key_last($recent),
            'max' => max($series),
            'slope_per_decade' => $a['slope_per_decade'] === null ? null : round($a['slope_per_decade'], 2),
            'confidence' => $a['confidence'],
            'from' => array_key_first($series),
            'to' => array_key_last($series),
            'level' => $worst <= $levels['low'] ? 'low' : ($worst <= $levels['moderate'] ? 'moderate' : 'high'),
        ];
    }

    /** Round to 2 significant digits (water volumes are estimates, never exact). */
    private function sig2(float $v): int
    {
        if ($v <= 0) {
            return 0;
        }
        $p = 10 ** (floor(log10($v)) - 1);

        return (int) (round($v / $p) * $p);
    }

    // ------------------------------------------------------------------ erosion

    /**
     * Soil erodibility K (t·ha·h/(ha·MJ·mm)), Williams (1995) EPIC equation:
     * K = 0.1317 × fcsand × fcl-si × forgc × fhisand, with sand, silt, clay in % and organic carbon in %.
     */
    public static function kFactor(float $sand, float $silt, float $clay, float $ocPct): float
    {
        $fcsand = 0.2 + 0.3 * exp(-0.0256 * $sand * (1 - $silt / 100));
        $fclsi = ($clay + $silt) > 0 ? ($silt / ($clay + $silt)) ** 0.3 : 1.0;
        $forgc = 1 - 0.25 * $ocPct / ($ocPct + exp(3.72 - 2.95 * $ocPct));
        $sn1 = 1 - $sand / 100;
        $fhisand = 1 - 0.7 * $sn1 / ($sn1 + exp(-5.51 + 22.9 * $sn1));

        return 0.1317 * $fcsand * $fclsi * $forgc * $fhisand;
    }

    /**
     * Erosion potential on bare soil (indicator, not a soil-loss estimate): points for the K class, the slope and the
     * heavy-rain exposure (erosivity proxy), summed into low / moderate / high. Null without slope or K.
     */
    public function erosion(?float $k, ?array $terrain, ?string $heavyLevel): ?array
    {
        if ($k === null || ! $terrain) {
            return null;
        }
        $kc = $this->get('erosion.k_classes');
        $kClass = $k < $kc['low'] ? 'low' : ($k <= $kc['high'] ? 'moderate' : 'high');
        $slope = (float) $terrain['slope_pct'];
        $slopePts = 3;
        foreach ($this->get('erosion.slope_points') as [$upTo, $pts]) {
            if ($slope <= $upTo) {
                $slopePts = $pts;
                break;
            }
        }
        $rainLevel = $heavyLevel ?? 'na';
        $points = $this->get('erosion.k_points')[$kClass] + $slopePts + $this->get('erosion.rain_points')[$rainLevel];
        $lv = $this->get('erosion.levels');

        return [
            'level' => $points <= $lv['low'] ? 'low' : ($points <= $lv['moderate'] ? 'moderate' : 'high'),
            'points' => $points,
            'k' => round($k, 4),
            'k_class' => $kClass,
            'slope_pct' => $slope,
            'rain_level' => $rainLevel,
        ];
    }

    /** NDVI history by growing season (VegetationService::analyze), with the sample point. Null without stored data. */
    public function vegetationSection(?array $stored): ?array
    {
        if (! $stored || ! $stored['series']) {
            return null;
        }
        foreach (['min_valid', 'peak_min', 'amplitude_min', 'evergreen_min', 'share_levels'] as $k) {
            $this->get("vegetation.$k"); // records the assumptions used
        }
        $a = VegetationService::analyze($stored['series'], $this->lc['vegetation']);

        return $a ? $a + ['sample' => $stored['sample']] : null;
    }

    // ------------------------------------------------------------------ fire history

    /**
     * Active fire detections around the point (FIRMS): counts per year within the configured radii, the share of
     * covered years with a detection within the smallest radius, and a level. Null when no FIRMS file was imported.
     */
    public function fireSection(?array $around): ?array
    {
        if (! $around || ! $around['years']) {
            return null;
        }
        [$near, $far] = $this->get('fire.radii_km');
        $levels = $this->get('fire.levels');
        $years = $around['years'];
        $n = count($years);
        $yearsNear = count(array_filter($years, fn ($c) => ($c[$near] ?? 0) > 0));
        $yearsFar = count(array_filter($years, fn ($c) => ($c[$far] ?? 0) > 0));
        $share = round(100 * $yearsNear / $n, 1);

        return [
            'near_km' => $near,
            'far_km' => $far,
            'total_near' => array_sum(array_column($years, $near)),
            'total_far' => array_sum(array_column($years, $far)),
            'years_near' => $yearsNear,
            'years_far' => $yearsFar,
            'years_covered' => $n,
            'share_near_pct' => $share,
            'from' => $around['from'],
            'to' => $around['to'],
            'instruments' => $around['instruments'],
            'by_year' => array_map(fn ($c) => ['near' => $c[$near] ?? 0, 'far' => $c[$far] ?? 0], $years),
            'level' => $share <= $levels['low'] ? 'low' : ($share <= $levels['moderate'] ? 'moderate' : 'high'),
        ];
    }

    private function cropRows(array $plans, ?array $soil, array $profile, ?array $drought): array
    {
        $rows = [];
        foreach ($this->crops as $key => $crop) {
            if ($crop['family'] === 'fallow') {
                continue;
            }
            $row = ['family' => $crop['family']];
            foreach (['rainfed' => false, 'irrigated' => true] as $mode => $irr) {
                $facts = $plans[$mode]['crops'][$key] ?? null;
                if (! $facts) {
                    $row[$mode] = null;
                    continue;
                }
                $factors = $this->classifyCrop($key, $facts, $soil, $profile, $drought, $irr);
                $row[$mode] = [
                    'class' => $this->worst($factors),
                    'limiting' => $this->limiting($factors),
                    'factors' => $factors,
                    'irrigation_mm' => $irr ? (isset($this->needs[$key]) ? (int) round($this->needs[$key], -1) : $facts['irrigation_mm']) : null,
                    'water_share' => $irr ? null : $facts['water_share'],
                ];
            }
            $rows[$key] = $row;
        }

        return $rows;
    }

    private function summary(array $rows, string $mode, ?array $plan): array
    {
        if (! $rows) {
            return ['class' => null, 'crop' => null, 'limiting' => null, 'factors' => [], 'opportunities' => [], 'best_class' => null, 'by_class' => []];
        }

        // Reference use: the best of the rainfed winter cereals (in the chosen water mode).
        $best = null;
        foreach ($this->lc['reference_use']['value'] as $key) {
            $r = $rows[$key][$mode] ?? null;
            if ($r && ($best === null || $this->rank($r['class']) < $this->rank($rows[$best][$mode]['class']))) {
                $best = $key;
            }
        }
        $ref = $best ? $rows[$best][$mode] : null;

        $byClass = [];
        foreach ($rows as $key => $r) {
            if ($r[$mode]) {
                $byClass[$r[$mode]['class']][] = $key;
            }
        }
        $bestClass = $this->classes[min(array_map(fn ($c) => $this->rank($c), array_keys($byClass)))] ?? null;

        return [
            'class' => $ref['class'] ?? null,
            'crop' => $best,
            'limiting' => $ref['limiting'] ?? null,
            'factors' => $ref['factors'] ?? [],
            'best_class' => $bestClass,
            'by_class' => $byClass,
            'opportunities' => $this->opportunities($rows, $mode, $byClass),
        ];
    }

    /** Two or three positive facts, each a code + parameters, in a fixed order of usefulness. */
    private function opportunities(array $rows, string $mode, array $byClass): array
    {
        $out = [];
        $good = array_merge($byClass['S1'] ?? [], $byClass['S2'] ?? []);

        if (! empty($byClass['S1'])) {
            $out[] = ['code' => 'crops_s1', 'crops' => $byClass['S1']];
        } elseif (! empty($byClass['S2'])) {
            $out[] = ['code' => 'crops_s2', 'crops' => $byClass['S2']];
        }

        $legumes = array_values(array_filter($good, fn ($k) => $this->crops[$k]['family'] === 'legume'));
        if ($legumes) {
            $out[] = ['code' => 'legumes', 'crops' => $legumes];
        }

        if ($mode === 'rainfed') {
            // Crops that are N or S3 rainfed but S1/S2 with irrigation (on this soil).
            $unlock = [];
            foreach ($rows as $k => $r) {
                if ($r['rainfed'] && $r['irrigated'] && $this->rank($r['rainfed']['class']) >= 2 && $this->rank($r['irrigated']['class']) <= 1) {
                    $unlock[] = $k;
                }
            }
            if ($unlock) {
                $out[] = ['code' => 'irrigation_unlocks', 'crops' => $unlock];
            }
        }

        $any = reset($rows)[$mode]['factors'] ?? [];
        if (($any['organic_carbon'] ?? null) === 'S1') {
            $out[] = ['code' => 'organic_matter'];
        }
        if (($any['frost'] ?? null) === 'S1' && count($out) < 3) {
            $out[] = ['code' => 'low_frost'];
        }

        return array_slice($out, 0, 3);
    }

    private function soilSection(?array $soil): ?array
    {
        if (! $soil) {
            return null;
        }

        return [
            'texture' => $soil['texture'],
            'texture_group' => $soil['texture_group'],
            'clay' => $soil['clay'], 'sand' => $soil['sand'], 'silt' => $soil['silt'],
            'ph' => $soil['ph'],
            'soc' => $soil['soc'],
            'om_percent' => $soil['om_percent'],
            'organic_matter' => $soil['organic_matter'],
            'nitrogen' => $soil['nitrogen'],
            'k_factor' => ($soil['sand'] !== null && $soil['silt'] !== null && $soil['clay'] !== null && $soil['soc'] !== null)
                ? round(self::kFactor((float) $soil['sand'], (float) $soil['silt'], (float) $soil['clay'], (float) $soil['soc'] / 10), 4) : null,
            'ph_band' => $soil['ph'] === null ? null : ($soil['ph'] < 6.5 ? 'acid' : ($soil['ph'] <= 7.5 ? 'neutral' : ($soil['ph'] <= 8.5 ? 'alkaline' : 'strong_alkaline'))),
            'sample' => $soil['sample'],
            'source' => $soil['source'],
            'fetched_at' => $soil['fetched_at'],
        ];
    }

    private function climateSection(array $profile, ?array $temperature): array
    {
        $t = null;
        if ($temperature && count($temperature['series']) >= 10) {
            $a = $temperature['analysis'];
            $recent = array_slice($temperature['series'], -10, null, true);
            $t = [
                'baseline_mean' => $a['baseline_mean'] === null ? null : round($a['baseline_mean'], 1),
                'recent_mean' => round(array_sum($recent) / count($recent), 1),
                'recent_from' => array_key_first($recent),
                'recent_to' => array_key_last($recent),
                'slope_per_decade' => $a['slope_per_decade'] === null ? null : round($a['slope_per_decade'], 2),
                'confidence' => $a['confidence'],
                'from' => array_key_first($temperature['series']),
                'to' => array_key_last($temperature['series']),
            ];
        }

        return [
            'temperature' => $t,
            'season_rain' => $this->indicator($profile['season_rain'] ?? null),
            'spring_heat_days' => $this->indicator($profile['spring_heat_days'] ?? null),
            'frost_days' => $this->indicator($profile['frost_days'] ?? null),
        ];
    }

    /** A season-profile indicator without its yearly series (kept small for the API). */
    private function indicator(?array $ind): ?array
    {
        return $ind ? array_diff_key($ind, ['series' => true]) : null;
    }

    /**
     * Data-confidence badge. One reason per weakness; the level follows the number of reasons.
     *
     * @return array{level: string, reasons: list<array>}
     */
    public function confidence(array $in, array $report): array
    {
        // Read the badge's own boundaries first, so the assumption count below includes them.
        $farKm = $this->get('confidence.far_km');
        $fewSeasons = $this->get('confidence.few_seasons');
        $highMax = $this->get('confidence.high_max');
        $mediumMax = $this->get('confidence.medium_max');
        $fallbackPct = $this->get('confidence.et0_fallback_pct');

        $reasons = [];
        $reasons[] = $in['soil'] ? ['code' => 'soil_model'] : ['code' => 'soil_missing'];
        $assumptions = count(array_unique($this->used));
        if ($assumptions) {
            $reasons[] = ['code' => 'assumptions', 'n' => $assumptions];
        }
        $missing = array_values(array_diff($report['not_assessed'], ['soil']));
        if ($missing) {
            $reasons[] = ['code' => 'missing', 'sources' => $missing];
        }
        if (($report['water']['irrigation']['hargreaves_pct'] ?? 0) > $fallbackPct) {
            $reasons[] = ['code' => 'et0_fallback', 'pct' => $report['water']['irrigation']['hargreaves_pct']];
        }
        $loc = $in['location'];
        if (! ($loc['is_preset'] ?? true) && ($loc['distance_km'] ?? 0) > $farKm) {
            $reasons[] = ['code' => 'far_point', 'km' => (int) round($loc['distance_km'])];
        }
        $n = $in['profile']['season_rain']['n'] ?? 0;
        if ($n > 0 && $n < $fewSeasons) {
            $reasons[] = ['code' => 'few_seasons', 'n' => $n];
        }

        $count = count($reasons);
        $level = $count <= $highMax ? 'high' : ($count <= $mediumMax ? 'medium' : 'low');

        return ['level' => $level, 'reasons' => $reasons];
    }

    // ------------------------------------------------------------------ helpers

    private function rank(?string $class): int
    {
        $i = $class === null ? false : array_search($class, $this->classes, true);

        return $i === false ? count($this->classes) : $i;
    }

    /** A config value under 'factors.…' or 'confidence.…', recording it when it is an assumption. */
    private function get(string $path): mixed
    {
        $node = data_get($this->lc, $path);
        if (is_array($node) && array_key_exists('value', $node)) {
            if (($node['source'] ?? null) === 'assumption') {
                $this->used[] = "land_check.$path";
            }

            return $node['value'];
        }

        return $node;
    }
}
