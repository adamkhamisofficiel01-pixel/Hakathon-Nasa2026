<?php

namespace App\Services;

/**
 * Preliminary environmental screening of a site before a construction project (real estate). Pure composition:
 * it only reuses data and methods that already exist for the land check and adds NO threshold or score of its
 * own. It never says a site is safe or buildable.
 *
 * - Observations: values of existing datasets, each with its provenance (source, nature, resolution).
 * - Points to investigate: raised only from levels the backend already computes (heavy-rain exposure level,
 *   bare-soil erosion indicator, fire-detection level), from the SoilGrids texture group (clayey topsoil, to be
 *   checked by the geotechnical study) and from the vegetation history (land that looked cultivated: check its
 *   agricultural status and zoning).
 * - Not assessed: what no dataset of TERRA SCOPE covers (flood hazard, seismic, geotechnical bearing capacity,
 *   zoning, title, utilities, access, groundwater, contamination), plus any dataset missing for this site.
 */
class SiteScreeningService
{
    /** Assessments TERRA SCOPE never makes for a site, whatever the data. Order = display order. */
    public const ALWAYS_NOT_ASSESSED = [
        'flood_hazard', 'seismic', 'geotechnical', 'zoning', 'title', 'utilities', 'access', 'groundwater', 'contamination',
    ];

    /** Provenance of each indicator: who measured or modeled it, how, at what resolution. */
    public const PROVENANCE = [
        'terrain' => ['source' => 'NASA SRTM 1 arc-second (Open Topo Data, srtm30m)', 'nature' => 'measured', 'derived' => 'slope (Horn 1981, 3 × 3 grid, 30 m)', 'resolution' => '30 m'],
        'soil' => ['source' => 'ISRIC SoilGrids v2.0', 'nature' => 'modeled', 'derived' => 'USDA texture, erodibility K (Williams 1995)', 'resolution' => '250 m, 0–30 cm'],
        'heavy_rain' => ['source' => 'NASA POWER (AG), daily PRECTOTCORR', 'nature' => 'modeled', 'derived' => 'days per year with ≥ 30 mm', 'resolution' => '≈ 50 km'],
        'temperature' => ['source' => 'NASA POWER (AG), monthly T2M', 'nature' => 'modeled', 'derived' => "Sen's slope, Mann–Kendall", 'resolution' => '≈ 50 km'],
        'vegetation' => ['source' => 'MODIS MOD13Q1 NDVI (ORNL DAAC)', 'nature' => 'measured', 'derived' => 'seasonal pattern', 'resolution' => '250 m, 16 days'],
        'fire' => ['source' => 'NASA FIRMS (VIIRS 375 m, MODIS 1 km)', 'nature' => 'measured', 'derived' => 'detections within 2 / 10 km', 'resolution' => '375 m / 1 km'],
        'erosion' => ['source' => 'SoilGrids K + SRTM slope + NASA POWER heavy rain', 'nature' => 'derived', 'derived' => 'bare-soil indicator (not a soil-loss estimate)', 'resolution' => '—'],
    ];

    public function __construct(private LandCheckService $lc) {}

    /**
     * @param  array  $in  [
     *     'soil' => SoilGridsService::present()|null, 'terrain' => TerrainService::present()|null,
     *     'heavy_rain' => [year => days], 'temperature' => ['analysis' => TrendAnalyzer::analyze(), 'series' => …]|null,
     *     'vegetation' => VegetationService::stored()|null, 'fire' => FireHistoryService::around()|null,
     * ]
     */
    public function screen(array $in): array
    {
        $in += ['soil' => null, 'terrain' => null, 'heavy_rain' => [], 'temperature' => null, 'vegetation' => null, 'fire' => null];

        $soil = $in['soil'] ? $this->soil($in['soil']) : null;
        $terrain = $in['terrain'];
        $heavy = $this->lc->heavyRain($in['heavy_rain']);
        $erosion = $this->lc->erosion($soil['k_factor'] ?? null, $terrain, $heavy['level'] ?? null);
        $vegetation = $this->lc->vegetationSection($in['vegetation']);
        $fire = $this->lc->fireSection($in['fire']);
        $temperature = $this->temperature($in['temperature']);

        $data = compact('terrain', 'soil', 'heavy', 'erosion', 'vegetation', 'fire', 'temperature');

        return [
            'terrain' => $terrain,
            'soil' => $soil,
            'heavy_rain' => $heavy,
            'erosion' => $erosion,
            'vegetation' => $vegetation,
            'fire' => $fire,
            'temperature' => $temperature,
            'observations' => $this->observations($data),
            'concerns' => $this->concerns($data),
            'not_assessed' => $this->notAssessed($data),
            'provenance' => self::PROVENANCE,
        ];
    }

    /** SoilGrids topsoil as shown in the report, with the land check's own K factor (same formula, same rounding). */
    private function soil(array $s): array
    {
        $k = ($s['sand'] !== null && $s['silt'] !== null && $s['clay'] !== null && $s['soc'] !== null)
            ? round(LandCheckService::kFactor((float) $s['sand'], (float) $s['silt'], (float) $s['clay'], (float) $s['soc'] / 10), 4)
            : null;

        return [
            'texture' => $s['texture'],
            'texture_group' => $s['texture_group'],
            'clay' => $s['clay'], 'sand' => $s['sand'], 'silt' => $s['silt'],
            'ph' => $s['ph'],
            'soc' => $s['soc'],
            'k_factor' => $k,
            'sample' => $s['sample'],
            'fetched_at' => $s['fetched_at'],
        ];
    }

    private function temperature(?array $t): ?array
    {
        if (! $t) {
            return null;
        }
        $a = $t['analysis'];
        $recent = array_slice($t['series'], -10, null, true);

        return [
            'baseline_mean' => $a['baseline_mean'] === null ? null : round($a['baseline_mean'], 1),
            'recent_mean' => round(array_sum($recent) / count($recent), 1),
            'recent_from' => array_key_first($recent),
            'recent_to' => array_key_last($recent),
            'slope_per_decade' => $a['slope_per_decade'] === null ? null : round($a['slope_per_decade'], 2),
            'confidence' => $a['confidence'],
        ];
    }

    /** Facts that were measured or modeled for this site (codes + values; wording is the client's). */
    private function observations(array $d): array
    {
        $out = [];
        if ($d['terrain']) {
            $out[] = ['code' => 'terrain', 'elevation' => $d['terrain']['elevation'], 'slope_pct' => $d['terrain']['slope_pct']];
        }
        if ($d['soil']) {
            $out[] = ['code' => 'soil', 'texture' => $d['soil']['texture'], 'texture_group' => $d['soil']['texture_group']];
        }
        if ($d['heavy']) {
            $out[] = ['code' => 'heavy_rain', 'median' => $d['heavy']['median'], 'max' => $d['heavy']['max'], 'mm' => $d['heavy']['mm']];
        }
        if ($d['vegetation']) {
            $out[] = ['code' => 'vegetation', 'pattern' => $d['vegetation']['pattern'], 'clear' => $d['vegetation']['clear_years'], 'n' => $d['vegetation']['n_years']];
        }
        if ($d['temperature'] && $d['temperature']['slope_per_decade'] !== null) {
            $out[] = ['code' => 'temperature', 'slope' => $d['temperature']['slope_per_decade'], 'confidence' => $d['temperature']['confidence']];
        }
        if ($d['fire']) {
            $out[] = ['code' => 'fire', 'level' => $d['fire']['level'], 'years_near' => $d['fire']['years_near'], 'years' => $d['fire']['years_covered']];
        }

        return $out;
    }

    /**
     * Points to investigate before buying. Each one quotes the existing backend level that raised it; no new
     * threshold is introduced. They are prompts for professional studies, never conclusions.
     */
    private function concerns(array $d): array
    {
        $out = [];
        if ($d['heavy'] && in_array($d['heavy']['level'], ['moderate', 'high'], true)) {
            $out[] = ['code' => 'heavy_rain', 'level' => $d['heavy']['level'], 'median' => $d['heavy']['median'], 'mm' => $d['heavy']['mm']];
        }
        if ($d['erosion'] && in_array($d['erosion']['level'], ['moderate', 'high'], true)) {
            $out[] = ['code' => 'erosion', 'level' => $d['erosion']['level'], 'slope_pct' => $d['erosion']['slope_pct'], 'k' => $d['erosion']['k']];
        }
        if ($d['soil'] && $d['soil']['texture_group'] === 'heavy') {
            $out[] = ['code' => 'clay_soil', 'texture' => $d['soil']['texture'], 'clay' => $d['soil']['clay']];
        }
        if ($d['vegetation'] && in_array($d['vegetation']['pattern'], ['most', 'evergreen'], true)) {
            $out[] = ['code' => 'farmland', 'pattern' => $d['vegetation']['pattern']];
        }
        if ($d['fire'] && in_array($d['fire']['level'], ['moderate', 'high'], true)) {
            $out[] = ['code' => 'fire', 'level' => $d['fire']['level'], 'years_near' => $d['fire']['years_near'], 'years' => $d['fire']['years_covered']];
        }

        return $out;
    }

    /** Always-unassessed topics, then datasets missing for this site. */
    private function notAssessed(array $d): array
    {
        $out = array_map(fn ($c) => ['code' => $c, 'reason' => 'no_dataset'], self::ALWAYS_NOT_ASSESSED);
        foreach (['terrain' => 'terrain', 'soil' => 'soil', 'vegetation' => 'vegetation', 'fire' => 'fire', 'heavy' => 'heavy_rain'] as $key => $code) {
            if (! $d[$key]) {
                $out[] = ['code' => $code, 'reason' => 'missing_data'];
            }
        }

        return $out;
    }
}
