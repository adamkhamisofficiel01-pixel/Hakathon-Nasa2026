<?php

namespace App\Services;

/**
 * Growing-season indicators for Moroccan rainfed field crops (pure PHP, no I/O).
 *
 * Each value is assigned to the HARVEST year Y of the season that runs from autumn Y−1 to spring Y:
 *
 * - season_rain:      rain from 1 Sep (Y−1) to 31 May (Y), mm (the rainfed cereal season)
 * - spring_heat_days: days with T2M_MAX ≥ heat threshold in Mar–May (Y): heat at flowering / grain filling
 * - frost_days:       days with T2M_MIN ≤ frost threshold in Dec (Y−1) – Feb (Y)
 * - season_dry_spell: longest run of days with rain < dry threshold in Nov (Y−1) – Mar (Y)
 * - season_gwetroot:  mean root-zone soil wetness (GWETROOT, 0–1) of the monthly means Nov (Y−1) – Apr (Y)
 *
 * A value is only produced when every day (or month) of its window is present: a season with a missing
 * day (fill value −999) is skipped for that indicator, never guessed. Thresholds come from config/crops.php
 * ('thresholds'), where each one cites its source.
 */
class SeasonIndicators
{
    public const NAMES = ['season_rain', 'spring_heat_days', 'frost_days', 'season_dry_spell', 'season_gwetroot'];

    /** Indicators where a HIGH value is the bad year (the others: a LOW value is bad). */
    public const HIGH_IS_BAD = ['spring_heat_days', 'frost_days', 'season_dry_spell'];

    public function __construct(
        private float $heatThreshold = 32.0,
        private float $frostThreshold = 0.0,
        private float $dryThreshold = 1.0,
    ) {}

    /** Build from the 'thresholds' section of config/crops.php (values carry their own source). */
    public static function fromConfig(array $thresholds): self
    {
        return new self(
            (float) $thresholds['spring_heat']['value'],
            (float) $thresholds['frost']['value'],
            (float) $thresholds['dry_day']['value'],
        );
    }

    /**
     * Daily indicators (all except season_gwetroot).
     *
     * @param  array<string, float>  $tmax  ['YYYYMMDD' => °C]
     * @param  array<string, float>  $tmin  ['YYYYMMDD' => °C]
     * @param  array<string, float>  $rain  ['YYYYMMDD' => mm/day]
     * @return array<string, array<int, float>>  [indicator => [harvest year => value]]
     */
    public function daily(array $tmax, array $tmin, array $rain): array
    {
        $clean = fn (array $a) => array_filter($a, fn ($v, $k) => preg_match('/^\d{8}$/', (string) $k) && $v !== null && $v > -990, ARRAY_FILTER_USE_BOTH);
        $tmax = $clean($tmax);
        $tmin = $clean($tmin);
        $rain = $clean($rain);

        $out = ['season_rain' => [], 'spring_heat_days' => [], 'frost_days' => [], 'season_dry_spell' => []];
        $dates = array_keys($tmax + $tmin + $rain);
        if (! $dates) {
            return $out;
        }
        $first = (int) substr((string) min($dates), 0, 4);
        $last = (int) substr((string) max($dates), 0, 4);

        for ($y = $first; $y <= $last; $y++) { // windows reaching before the first day are incomplete → skipped
            // Rain, 1 Sep (Y−1) – 31 May (Y)
            $days = $this->window("$y-09-01", "$y-05-31", -1);
            if ($vals = $this->values($rain, $days)) {
                $out['season_rain'][$y] = round(array_sum($vals), 1);
            }

            // Heat at flowering, 1 Mar – 31 May (Y)
            $days = $this->window("$y-03-01", "$y-05-31");
            if ($vals = $this->values($tmax, $days)) {
                $out['spring_heat_days'][$y] = (float) count(array_filter($vals, fn ($t) => $t >= $this->heatThreshold));
            }

            // Frost, 1 Dec (Y−1) – end of Feb (Y)
            $days = $this->window("$y-12-01", $y . '-02-' . $this->febDays($y), -1);
            if ($vals = $this->values($tmin, $days)) {
                $out['frost_days'][$y] = (float) count(array_filter($vals, fn ($t) => $t <= $this->frostThreshold));
            }

            // Longest dry spell, 1 Nov (Y−1) – 31 Mar (Y)
            $days = $this->window("$y-11-01", "$y-03-31", -1);
            if ($vals = $this->values($rain, $days)) {
                $run = $longest = 0;
                foreach ($vals as $p) {
                    $run = $p < $this->dryThreshold ? $run + 1 : 0;
                    $longest = max($longest, $run);
                }
                $out['season_dry_spell'][$y] = (float) $longest;
            }
        }

        return $out;
    }

    /**
     * Mean root-zone wetness Nov (Y−1) – Apr (Y), from monthly GWETROOT.
     *
     * @param  array<string, float>  $monthly  ['YYYYMM' => 0–1] (fill values and month "13" are ignored)
     * @return array<int, float>  [harvest year => mean wetness]
     */
    public function gwetroot(array $monthly): array
    {
        $years = [];
        foreach (array_keys($monthly) as $ym) {
            if (preg_match('/^(\d{4})(0[1-9]|1[0-2])$/', (string) $ym, $m)) {
                $years[(int) $m[1]] = true;
            }
        }

        $out = [];
        foreach (array_keys($years) as $y) {
            $keys = [($y - 1) . '11', ($y - 1) . '12', "{$y}01", "{$y}02", "{$y}03", "{$y}04"];
            $vals = [];
            foreach ($keys as $k) {
                $v = $monthly[$k] ?? null;
                if ($v === null || $v <= -990) {
                    continue 2;
                }
                $vals[] = (float) $v;
            }
            $out[$y] = round(array_sum($vals) / 6, 3);
        }
        ksort($out);

        return $out;
    }

    /**
     * Days per calendar year with daily rain ≥ $mm (heavy-rainfall exposure; not a flood model).
     * Only years with at least 360 valid days are counted.
     *
     * @param  array<string, float>  $rain  ['YYYYMMDD' => mm/day]
     * @return array<int, float>  [year => days]
     */
    public static function heavyRainDays(array $rain, float $mm): array
    {
        $days = $valid = [];
        foreach ($rain as $d => $v) {
            if (! preg_match('/^\d{8}$/', (string) $d) || $v === null || $v <= -990) {
                continue;
            }
            $y = (int) substr((string) $d, 0, 4);
            $valid[$y] = ($valid[$y] ?? 0) + 1;
            $days[$y] = ($days[$y] ?? 0) + ($v >= $mm ? 1 : 0);
        }
        $out = [];
        foreach ($valid as $y => $n) {
            if ($n >= 360) {
                $out[$y] = (float) $days[$y];
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Monthly mean of daily values (e.g. mean daily Tmax), for months with at least 25 valid days.
     *
     * @param  array<string, float>  $daily  ['YYYYMMDD' => value]
     * @return array<string, float>  ['YYYYMM' => mean]
     */
    public static function monthlyMeans(array $daily): array
    {
        $sum = $n = [];
        foreach ($daily as $d => $v) {
            if (! preg_match('/^\d{8}$/', (string) $d) || $v === null || $v <= -990) {
                continue;
            }
            $ym = substr((string) $d, 0, 6);
            $sum[$ym] = ($sum[$ym] ?? 0) + $v;
            $n[$ym] = ($n[$ym] ?? 0) + 1;
        }
        $out = [];
        foreach ($sum as $ym => $total) {
            if ($n[$ym] >= 25) {
                $out[$ym] = round($total / $n[$ym], 2);
            }
        }
        ksort($out);

        return $out;
    }

    /** Percentile with linear interpolation between closest ranks (same as numpy's default). */
    public static function percentile(array $values, float $p): float
    {
        sort($values);
        $n = count($values);
        if ($n === 0) {
            return NAN;
        }
        $pos = ($n - 1) * $p / 100;
        $lo = (int) floor($pos);
        $hi = min($lo + 1, $n - 1);

        return $values[$lo] + ($values[$hi] - $values[$lo]) * ($pos - $lo);
    }

    /** List of 'YYYYMMDD' from $from to $to; the start date's year is shifted by $startYearOffset. */
    private function window(string $from, string $to, int $startYearOffset = 0): array
    {
        $start = new \DateTimeImmutable($from);
        if ($startYearOffset) {
            $start = $start->modify("{$startYearOffset} year");
        }
        $end = new \DateTimeImmutable($to);

        $days = [];
        for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
            $days[] = $d->format('Ymd');
        }

        return $days;
    }

    /** The values for these days in order, or null if any day is missing. */
    private function values(array $series, array $days): ?array
    {
        $out = [];
        foreach ($days as $d) {
            if (! isset($series[$d])) {
                return null;
            }
            $out[] = (float) $series[$d];
        }

        return $out;
    }

    private function febDays(int $y): string
    {
        return (($y % 4 === 0 && $y % 100 !== 0) || $y % 400 === 0) ? '29' : '28';
    }
}
