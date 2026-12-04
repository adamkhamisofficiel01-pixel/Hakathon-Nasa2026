<?php

namespace App\Services;

use App\Models\City;
use App\Models\SoilProfile;
use App\Models\TerrainProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Vegetation history (land check, optional): MODIS MOD13Q1 NDVI, 250 m, 16-day composites, from the ORNL DAAC
 * MODIS/VIIRS Land Product Subsets REST API (https://modis.ornl.gov/data/modis_webservice.html).
 *
 * The API allows at most 10 MODIS dates per request (checked 2026-11-14) and answered in about 1 minute per request,
 * so ~23 requests per location for 10 growing seasons: fetched ONLY by `php artisan vegetation:sync` (resumable),
 * never during a web request. The report reads the database. Measured at the same farmland point as slope and soil.
 *
 * It answers "has this place looked cultivated or vegetated in past years?": a hint about past land use, not proof.
 */
class VegetationService
{
    public const URL = 'https://modis.ornl.gov/rst/api/v1/MOD13Q1/subset';
    public const BAND = '250m_16_days_NDVI';
    public const SOURCE = 'MODIS MOD13Q1 NDVI 250 m (ORNL DAAC)';
    public const DATES_PER_REQUEST = 10;
    /** MOD13Q1 valid NDVI range is −2000 … 10000 (scale 0.0001); −3000 is the fill value. */
    private const VALID_MIN = -2000;

    /** The 16-day composite start dates (day of year 1, 17, …, 353) from $from to $to, as ['A2023001' => '2023-01-01']. */
    public static function composites(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $out = [];
        for ($y = $from->year; $y <= $to->year; $y++) {
            for ($doy = 1; $doy <= 353; $doy += 16) {
                $d = CarbonImmutable::create($y, 1, 1)->addDays($doy - 1);
                if ($d->betweenIncluded($from, $to)) {
                    $out[sprintf('A%d%03d', $y, $doy)] = $d->toDateString();
                }
            }
        }

        return $out;
    }

    /** Harvest years covered by default: the last N complete Sep–Aug seasons. */
    public static function defaultRange(int $seasons, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now();
        $lastHarvest = $today->month >= 9 ? $today->year : $today->year - 1;
        $firstHarvest = $lastHarvest - $seasons + 1;

        return [CarbonImmutable::create($firstHarvest - 1, 9, 1), CarbonImmutable::create($lastHarvest, 8, 31)];
    }

    /**
     * Fetch and store the NDVI of a location for [$from, $to], 10 dates per request, skipping dates already stored.
     * $progress(int $done, int $total) is called after each request. Returns the number of values stored.
     * Throws if a request fails (what was stored before stays: the command can be run again to resume).
     */
    public function sync(City $city, CarbonImmutable $from, CarbonImmutable $to, int $pause = 1, ?callable $progress = null): int
    {
        [$lat, $lon] = $this->samplePoint($city);
        $stored = DB::table('ndvi_observations')->where('city_id', $city->id)->pluck('observed_on')
            ->map(fn ($d) => substr((string) $d, 0, 10))->flip();
        $todo = array_filter(self::composites($from, $to), fn ($d) => ! isset($stored[$d]));
        $chunks = array_chunk($todo, self::DATES_PER_REQUEST, true);
        $count = 0;

        foreach ($chunks as $i => $chunk) {
            if ($i > 0 && $pause > 0) {
                \Illuminate\Support\Sleep::sleep($pause);
            }
            $codes = array_keys($chunk);
            $json = Http::withOptions(['force_ip_resolve' => 'v4'])->acceptJson()
                ->connectTimeout(15)->timeout(150)->retry(4, 15000)
                ->get(self::URL, [
                    'latitude' => round($lat, 5), 'longitude' => round($lon, 5), 'band' => self::BAND,
                    'startDate' => $codes[0], 'endDate' => end($codes), 'kmAboveBelow' => 0, 'kmLeftRight' => 0,
                ])->throw()->json();

            $rows = [];
            $scale = (float) ($json['scale'] ?? 0.0001);
            foreach ($json['subset'] ?? [] as $s) {
                $raw = $s['data'][0] ?? null;
                if (! is_numeric($raw) || $raw < self::VALID_MIN || empty($s['calendar_date'])) {
                    continue;
                }
                $rows[] = [
                    'city_id' => $city->id, 'observed_on' => $s['calendar_date'], 'ndvi' => round($raw * $scale, 4),
                    'sample_lat' => $lat, 'sample_lon' => $lon, 'created_at' => now(), 'updated_at' => now(),
                ];
            }
            if ($rows) {
                DB::table('ndvi_observations')->upsert($rows, ['city_id', 'observed_on'], ['ndvi', 'sample_lat', 'sample_lon', 'updated_at']);
            }
            $count += count($rows);
            if ($progress) {
                $progress($i + 1, count($chunks));
            }
        }

        return $count;
    }

    /** Stored NDVI series of a location ['Y-m-d' => ndvi] and its sample point (null if none). */
    public function stored(City $city): ?array
    {
        $rows = DB::table('ndvi_observations')->where('city_id', $city->id)->orderBy('observed_on')
            ->get(['observed_on', 'ndvi', 'sample_lat', 'sample_lon']);
        if ($rows->isEmpty()) {
            return null;
        }

        return [
            'series' => $rows->mapWithKeys(fn ($r) => [substr((string) $r->observed_on, 0, 10) => (float) $r->ndvi])->all(),
            'sample' => ['lat' => (float) $rows->first()->sample_lat, 'lon' => (float) $rows->first()->sample_lon],
        ];
    }

    /** Same farmland point as the slope, else the soil sample, else the location itself. */
    private function samplePoint(City $city): array
    {
        $t = TerrainProfile::where('city_id', $city->id)->first();
        if ($t) {
            return [(float) $t->sample_lat, (float) $t->sample_lon];
        }
        $s = SoilProfile::where('city_id', $city->id)->first();
        if ($s && $s->sample_lat !== null) {
            return [(float) $s->sample_lat, (float) $s->sample_lon];
        }

        return [(float) $city->latitude, (float) $city->longitude];
    }

    /**
     * Pure analysis of a series ['Y-m-d' => ndvi] by growing season (harvest year Y = Sep Y−1 … Aug Y):
     * peak NDVI over Nov–May, post-harvest minimum over Jun–Aug, "clear growing-season peak" when the peak and the
     * amplitude reach the configured minima, "green all year" when the summer minimum stays high. Also the median
     * seasonal curve (23 composites, September first) and the latest season's curve.
     */
    public static function analyze(array $series, array $cfg): ?array
    {
        $seasons = [];
        foreach ($series as $date => $v) {
            $d = CarbonImmutable::parse($date);
            $harvest = $d->month >= 9 ? $d->year + 1 : $d->year;
            $slot = $d->month >= 9
                ? intdiv($d->dayOfYear - 1, 16) - 16          // Sep–Dec composites: DOY 257 … 353 → slots 0 … 6
                : intdiv($d->dayOfYear - 1, 16) + 7;          // Jan–Aug composites: DOY 1 … 241 → slots 7 … 22
            $seasons[$harvest][$slot] = ['ndvi' => $v, 'month' => $d->month, 'date' => $date];
        }
        ksort($seasons);

        $years = [];
        foreach ($seasons as $y => $slots) {
            if (count($slots) < $cfg['min_valid']['value']) {
                continue;
            }
            $grow = array_filter($slots, fn ($s) => in_array($s['month'], [11, 12, 1, 2, 3, 4, 5], true));
            $summer = array_filter($slots, fn ($s) => in_array($s['month'], [6, 7, 8], true));
            if (! $grow || ! $summer) {
                continue;
            }
            $peakSlot = array_reduce(array_keys($grow), fn ($c, $k) => $c === null || $grow[$k]['ndvi'] > $grow[$c]['ndvi'] ? $k : $c);
            $peak = $grow[$peakSlot]['ndvi'];
            $summerMin = min(array_column($summer, 'ndvi'));
            $years[$y] = [
                'peak' => round($peak, 2),
                'peak_date' => $grow[$peakSlot]['date'],
                'summer_min' => round($summerMin, 2),
                'clear' => $peak >= $cfg['peak_min']['value'] && ($peak - $summerMin) >= $cfg['amplitude_min']['value'],
                'evergreen' => $summerMin >= $cfg['evergreen_min']['value'],
            ];
        }
        if (! $years) {
            return null;
        }

        $curve = [];
        for ($slot = 0; $slot < 23; $slot++) {
            $vals = [];
            foreach (array_keys($years) as $y) {
                if (isset($seasons[$y][$slot])) {
                    $vals[] = $seasons[$y][$slot]['ndvi'];
                }
            }
            $curve[$slot] = $vals ? round(SeasonIndicators::percentile($vals, 50), 3) : null;
        }
        $latestYear = array_key_last($years);
        $latest = [];
        for ($slot = 0; $slot < 23; $slot++) {
            $latest[$slot] = isset($seasons[$latestYear][$slot]) ? round($seasons[$latestYear][$slot]['ndvi'], 3) : null;
        }

        $n = count($years);
        $clear = count(array_filter($years, fn ($y) => $y['clear']));
        $evergreen = count(array_filter($years, fn ($y) => $y['evergreen']));
        $share = (int) round(100 * $clear / $n);
        $lv = $cfg['share_levels']['value'];

        return [
            'years' => $years,
            'n_years' => $n,
            'from' => array_key_first($years),
            'to' => $latestYear,
            'clear_years' => $clear,
            'share_clear_pct' => $share,
            'evergreen_years' => $evergreen,
            'pattern' => $evergreen * 2 > $n ? 'evergreen' : ($share >= $lv['most'] ? 'most' : ($share >= $lv['some'] ? 'some' : 'rare')),
            'curve' => $curve,
            'latest' => $latest,
        ];
    }
}
