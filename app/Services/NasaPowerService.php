<?php

namespace App\Services;

use App\Models\City;
use App\Models\ClimateData;
use App\Models\ClimateIndicator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * NASA POWER data for a city (community AG):
 * - monthly T2M (°C), PRECTOTCORR (mm/day → stored as mm/month), GWETROOT and GWETTOP (soil wetness, 0–1),
 *   RH2M (%), WS2M (m/s) and ALLSKY_SFC_SW_DWN (MJ/m²/day, for the land check ET0), stored month by month in
 *   `climate_data`; the cell elevation of the response is kept in cities.power_elevation;
 * - daily T2M_MAX, T2M_MIN, PRECTOTCORR, reduced to yearly farmer indicators and growing-season indicators
 *   stored in `climate_indicators` (daily values themselves are not stored), plus monthly means of the daily
 *   T2M_MAX / T2M_MIN (T2M_MAX_AVG / T2M_MIN_AVG in `climate_data`: the monthly T2M_MAX of the API is the month's
 *   hottest day, not the mean needed by FAO-56) and yearly heavy-rain days.
 *
 * Database first, NASA second. Pages read from the database and stored data is ALWAYS served, however old: only `php artisan climate:sync` (run
 * monthly by the scheduler) refreshes it. NASA is called during a web request only for a location
 * with no data at all, with a single short attempt, so a page never waits on a slow NASA.
 *
 * Verified against the live API (2026-11-13): monthly endpoint accepts start=1981 to the
 * current year in one request (~1 s); fill value is -999; key "YYYY13" is the annual value;
 * months not yet published in the current year come back as -999. GWETROOT / GWETTOP are returned by the
 * AG community for Morocco (checked 2026-11-14: same date range, same fill value). RH2M, WS2M and
 * ALLSKY_SFC_SW_DWN are returned too (checked 2026-11-14 for Meknès).
 */
class NasaPowerService
{
    public const FIRST_YEAR = 1981;
    /** On-demand fetch during a web request: one attempt, short timeout (PHP's limit is 30 s). */
    public const ON_DEMAND_TIMEOUT = 20;
    public const PARAMS = ['T2M', 'PRECTOTCORR', 'GWETROOT', 'GWETTOP', 'RH2M', 'WS2M', 'ALLSKY_SFC_SW_DWN'];
    /** Monthly means of daily values, computed from the daily download (FAO-56 needs mean daily Tmax / Tmin). */
    public const DAILY_MEANS = ['T2M_MAX' => 'T2M_MAX_AVG', 'T2M_MIN' => 'T2M_MIN_AVG'];
    /** Monthly inputs of the land check water balance (ET0 + rain). */
    public const WATER_PARAMS = ['PRECTOTCORR', 'RH2M', 'WS2M', 'ALLSKY_SFC_SW_DWN', 'T2M_MAX_AVG', 'T2M_MIN_AVG'];
    public const DAILY_PARAMS = ['T2M_MAX', 'T2M_MIN', 'PRECTOTCORR'];
    public const MAP_KEY = 'trends-map';

    /**
     * Annual series for the trend analysis (complete years only), cached 24 h.
     * With $allowFetch = false (map), NASA is never called: only stored data is used.
     *
     * @return array{temperature: array<int,float>, precipitation: array<int,float>, from: int|null, to: int|null, updated: string|null}
     */
    public function series(City $city, bool $allowFetch = true): array
    {
        if ($allowFetch) {
            $this->ensureData($city);
        }

        return Cache::remember($this->seriesKey($city), config('nasa.cache_climate'), function () use ($city) {
            $monthly = $this->monthly($city);
            $temp = [];
            $rain = [];

            foreach ($this->completeYears($monthly) as $year) {
                $t = $p = [];
                for ($m = 1; $m <= 12; $m++) {
                    $ym = sprintf('%d%02d', $year, $m);
                    $t[] = $monthly['T2M'][$ym];
                    $p[] = $monthly['PRECTOTCORR'][$ym];
                }
                $temp[$year] = array_sum($t) / 12;   // mean of the 12 monthly means
                $rain[$year] = array_sum($p);        // total of the 12 monthly totals (mm)
            }

            $years = array_keys($temp);

            return [
                'temperature'   => $temp,
                'precipitation' => $rain,
                'from'          => $years ? min($years) : null,
                'to'            => $years ? max($years) : null,
                'updated'       => $this->lastUpdate($city),
            ];
        });
    }


    /**
     * Fetch the full monthly record from NASA POWER and store it. Used by climate:sync and ensureData().
     * Retries 3 times (climate:sync), or one short attempt when called during a web request ($onDemand).
     * Returns the number of months stored.
     */
    public function sync(City $city, bool $onDemand = false): int
    {
        $json = $this->fetchMonthly($city, self::FIRST_YEAR, (int) now()->format('Y'), $onDemand);
        $data = $json['properties']['parameter'] ?? [];
        $count = $this->persist($city, $data);
        $z = $json['geometry']['coordinates'][2] ?? null; // mean elevation of the POWER cell (m)
        if (is_numeric($z) && $city->exists) {
            $city->forceFill(['power_elevation' => round((float) $z, 1)])->save();
        }

        // Mean root-zone wetness of each growing season (Nov–Apr), from the monthly GWETROOT.
        $this->storeIndicators($city, ['season_gwetroot' => $this->seasons()->gwetroot($data['GWETROOT'] ?? [])]);
        $this->forget($city);

        return $count;
    }

    /**
     * Fetch NASA POWER daily data (T2M_MAX, T2M_MIN, PRECTOTCORR) since 1981 and store, in `climate_indicators`,
     * the yearly farmer indicators (calendar years) and the growing-season indicators (by harvest year).
     * Daily values themselves are not stored (~17 000 days per city). Returns the number of complete years.
     */
    public function syncIndicators(City $city, FarmIndicators $calc, bool $onDemand = false): int
    {
        $data = $this->client($onDemand, 60)
            ->get(config('nasa.power_url'), [ // daily endpoint
                'parameters' => implode(',', self::DAILY_PARAMS),
                'community'  => 'AG',
                'longitude'  => $city->longitude,
                'latitude'   => $city->latitude,
                'start'      => self::FIRST_YEAR . '0101',
                'end'        => now()->format('Ymd'),
                'format'     => 'JSON',
            ])->throw()->json('properties.parameter') ?? [];

        $yearly = $calc->compute($data['T2M_MAX'] ?? [], $data['PRECTOTCORR'] ?? []);
        $season = $this->seasons()->daily($data['T2M_MAX'] ?? [], $data['T2M_MIN'] ?? [], $data['PRECTOTCORR'] ?? []);

        $heavyMm = (float) config('land_check.heavy_rain.mm.value', 30);
        $this->storeIndicators($city, $yearly + $season + [
            'heavy_rain_days' => SeasonIndicators::heavyRainDays($data['PRECTOTCORR'] ?? [], $heavyMm),
        ]);
        foreach (self::DAILY_MEANS as $daily => $param) {
            $this->persistValues($city, $param, SeasonIndicators::monthlyMeans($data[$daily] ?? []), '°C');
        }
        $this->forget($city);

        return count($yearly['hot_days']);
    }

    /** True when the growing-season indicators (from daily data) have been stored for this city. */
    public function hasSeasonData(City $city): bool
    {
        return ClimateIndicator::where('city_id', $city->id)->where('indicator', 'season_rain')->exists();
    }

    /**
     * The "changing conditions" input of the rotation planner. For each growing-season indicator: the median,
     * the bad-year value (20th percentile for rain and wetness, 80th for heat, frost and dry spell), the
     * last-10-season mean against the 1991–2020 mean, and the Sen's slope / Mann–Kendall trend.
     * Database only (never NASA), cached. An indicator with fewer than 10 seasons is null.
     *
     * @return array<string, array|null>
     */
    public function seasonProfile(City $city): array
    {
        return Cache::remember("season-profile:{$city->id}", config('nasa.cache_climate'), function () use ($city) {
            $analyzer = new TrendAnalyzer;
            $all = $this->indicators($city);
            $out = [];

            foreach (SeasonIndicators::NAMES as $name) {
                $s = $all[$name] ?? [];
                ksort($s);
                if (count($s) < 10) {
                    $out[$name] = null;
                    continue;
                }

                $r = $analyzer->analyze($s);
                $recent = array_slice($s, -10, null, true);
                $badPct = in_array($name, SeasonIndicators::HIGH_IS_BAD, true) ? 80 : 20;
                $p = fn (float $q) => round(SeasonIndicators::percentile(array_values($s), $q), 3);

                $out[$name] = [
                    'n' => count($s),
                    'from' => array_key_first($s),
                    'to' => array_key_last($s),
                    'median' => $p(50),
                    'p20' => $p(20),
                    'p80' => $p(80),
                    'bad_year' => $p($badPct),
                    'bad_percentile' => $badPct,
                    'recent_mean' => round(array_sum($recent) / count($recent), 3),
                    'recent_from' => array_key_first($recent),
                    'recent_to' => array_key_last($recent),
                    'baseline_mean' => $r['baseline_mean'] === null ? null : round($r['baseline_mean'], 3),
                    'slope_per_decade' => $r['slope_per_decade'] === null ? null : round($r['slope_per_decade'], 3),
                    'p_value' => $r['p_value'] === null ? null : round($r['p_value'], 4),
                    'confidence' => $r['confidence'],
                    'series' => $s,
                ];
            }

            return $out;
        });
    }

    /**
     * Stored yearly indicators, limited to the years of the monthly trend period.
     *
     * @return array<string, array<int, float>> [indicator => [year => value]] (empty if never synced)
     */
    public function indicators(City $city, ?int $toYear = null): array
    {
        $out = [];
        $rows = ClimateIndicator::where('city_id', $city->id)
            ->when($toYear, fn ($q) => $q->where('year', '<=', $toYear))
            ->orderBy('year')
            ->get(['indicator', 'year', 'value']);

        foreach ($rows as $r) {
            $out[$r->indicator][$r->year] = $r->value;
        }

        return $out;
    }

    /**
     * Stored data is always served, however old (climate:sync refreshes it). Only a city with no data
     * at all is fetched now, with one short attempt; if that fails the caller shows "NASA unavailable".
     */
    public function ensureData(City $city): void
    {
        if (ClimateData::where('city_id', $city->id)->exists()) {
            return;
        }

        $this->sync($city, onDemand: true);
    }

    /** Last complete year available for the city (null if none). */
    public function lastCompleteYear(City $city): ?int
    {
        return $this->series($city)['to'];
    }

    /**
     * Stored monthly inputs of the land check water balance (database only, never NASA).
     *
     * @return array{monthly: array<string, array<string, float>>, elevation: float|null}
     */
    public function waterInputs(City $city): array
    {
        return ['monthly' => $this->monthly($city, self::WATER_PARAMS), 'elevation' => $city->power_elevation === null ? null : (float) $city->power_elevation];
    }

    /** @return array<string, array<string,float>> [parameter => ['YYYYMM' => value]] */
    private function monthly(City $city, ?array $params = null): array
    {
        $params ??= self::PARAMS;
        $out = array_fill_keys($params, []);
        $rows = ClimateData::where('city_id', $city->id)
            ->whereIn('parameter', $params)
            ->orderBy('recorded_at')
            ->get(['parameter', 'recorded_at', 'value']);

        foreach ($rows as $r) {
            if ($r->value !== null) {
                $out[$r->parameter][$r->recorded_at->format('Ym')] = (float) $r->value;
            }
        }

        return $out;
    }

    /** Years where all 12 months exist for both parameters. */
    private function completeYears(array $monthly): array
    {
        $years = [];
        foreach (array_keys($monthly['T2M']) as $ym) {
            $years[(int) substr($ym, 0, 4)] = true;
        }

        $complete = [];
        foreach (array_keys($years) as $year) {
            $ok = true;
            for ($m = 1; $m <= 12 && $ok; $m++) {
                $ym = sprintf('%d%02d', $year, $m);
                $ok = isset($monthly['T2M'][$ym], $monthly['PRECTOTCORR'][$ym]);
            }
            if ($ok) {
                $complete[] = $year;
            }
        }
        sort($complete);

        return $complete;
    }

    private function fetchMonthly(City $city, int $fromYear, int $toYear, bool $onDemand = false): array
    {
        $url = str_replace('/daily/', '/monthly/', config('nasa.power_url'));

        $response = $this->client($onDemand, 30)
            ->get($url, [
                'parameters' => implode(',', self::PARAMS),
                'community'  => 'AG',
                'longitude'  => $city->longitude,
                'latitude'   => $city->latitude,
                'start'      => $fromYear,
                'end'        => $toYear,
                'format'     => 'JSON',
            ])->throw();

        return $response->json() ?? [];
    }

    /** Store valid months (mm/day → mm/month for precipitation). Returns rows written. */
    private function persist(City $city, array $data): int
    {
        $now = now();
        $rows = [];

        foreach (self::PARAMS as $param) {
            foreach ($data[$param] ?? [] as $ym => $v) {
                // Valid keys are YYYYMM with month 01..12 (month 13 is the annual value); -999 is the fill value.
                if (! preg_match('/^\d{4}(0[1-9]|1[0-2])$/', (string) $ym) || $v === null || $v <= -990) {
                    continue;
                }
                $year = (int) substr($ym, 0, 4);
                $month = (int) substr($ym, 4, 2);
                $isRain = $param === 'PRECTOTCORR';
                $value = $isRain ? (float) $v * Carbon::create($year, $month, 1)->daysInMonth : (float) $v;

                $rows[] = [
                    'city_id' => $city->id, 'parameter' => $param,
                    'recorded_at' => sprintf('%d-%02d-01', $year, $month),
                    'value' => round($value, 2),
                    'unit' => match ($param) {
                        'T2M' => '°C', 'PRECTOTCORR' => 'mm', 'RH2M' => '%', 'WS2M' => 'm/s', 'ALLSKY_SFC_SW_DWN' => 'MJ/m2/day',
                        default => '1', // GWET*: 0–1
                    },
                    'source' => 'NASA POWER', 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }

        // Chunked so each statement stays well under SQLite and PostgreSQL bind limits.
        foreach (array_chunk($rows, 500) as $chunk) {
            ClimateData::upsert($chunk, ['city_id', 'parameter', 'recorded_at'], ['value', 'unit', 'source', 'updated_at']);
        }

        return count($rows);
    }

    /** Upsert one computed monthly series ['YYYYMM' => value] into climate_data. */
    private function persistValues(City $city, string $param, array $values, string $unit): void
    {
        $now = now();
        $rows = [];
        foreach ($values as $ym => $v) {
            $rows[] = [
                'city_id' => $city->id, 'parameter' => $param,
                'recorded_at' => sprintf('%s-%s-01', substr((string) $ym, 0, 4), substr((string) $ym, 4, 2)),
                'value' => round($v, 2), 'unit' => $unit, 'source' => 'NASA POWER (daily mean)',
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            ClimateData::upsert($chunk, ['city_id', 'parameter', 'recorded_at'], ['value', 'unit', 'source', 'updated_at']);
        }
    }

    /** HTTP client: 3 attempts for the sync command, a single attempt of ≤ 20 s during a web request. */
    private function client(bool $onDemand, int $timeout): \Illuminate\Http\Client\PendingRequest
    {
        $http = Http::withOptions(['force_ip_resolve' => 'v4'])->connectTimeout(10);

        return $onDemand
            ? $http->timeout(self::ON_DEMAND_TIMEOUT)
            : $http->timeout($timeout)->retry(3, 2000);
    }

    /** Upsert [indicator => [year => value]] into climate_indicators (chunked for SQLite / PostgreSQL bind limits). */
    private function storeIndicators(City $city, array $indicators): void
    {
        $now = now();
        $rows = [];
        foreach ($indicators as $indicator => $series) {
            foreach ($series as $year => $value) {
                $rows[] = [
                    'city_id' => $city->id, 'year' => $year, 'indicator' => $indicator, 'value' => $value,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            ClimateIndicator::upsert($chunk, ['city_id', 'year', 'indicator'], ['value', 'updated_at']);
        }
    }

    private function seasons(): SeasonIndicators
    {
        return SeasonIndicators::fromConfig(config('crops.thresholds'));
    }

    /** Clear every cached result derived from this city's data. */
    private function forget(City $city): void
    {
        Cache::forget($this->seriesKey($city));
        Cache::forget("season-profile:{$city->id}");
        Cache::forget(self::MAP_KEY);
    }

    private function lastUpdate(City $city): ?string
    {
        $last = ClimateData::where('city_id', $city->id)->max('updated_at');

        return $last ? Carbon::parse($last)->toDateString() : null;
    }

    private function seriesKey(City $city): string
    {
        return "power-series:{$city->id}";
    }
}
