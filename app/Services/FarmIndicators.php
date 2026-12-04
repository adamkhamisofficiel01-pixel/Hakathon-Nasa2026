<?php

namespace App\Services;

/**
 * Farmer-relevant yearly indicators from NASA POWER daily data (pure PHP, no I/O).
 *
 * - hot_days:      days with T2M_MAX ≥ 35 °C (heat stress for crops and livestock)
 * - dry_days:      days with precipitation < 1 mm (the usual "wet day" threshold)
 * - max_dry_spell: longest run of consecutive dry days inside the calendar year
 *                  (a spell is cut at 1 January, so each year is computed on its own)
 *
 * Only complete years are kept: a year with any missing day (fill value -999) is skipped.
 */
class FarmIndicators
{
    public const HOT_THRESHOLD = 35.0; // °C
    public const DRY_THRESHOLD = 1.0;  // mm/day

    public const NAMES = ['hot_days', 'dry_days', 'max_dry_spell'];

    /**
     * @param  array<string, float>  $tmax  ['YYYYMMDD' => °C]
     * @param  array<string, float>  $rain  ['YYYYMMDD' => mm/day]
     * @return array<string, array<int, int>>  [indicator => [year => value]]
     */
    public function compute(array $tmax, array $rain): array
    {
        $byYear = [];
        foreach ($tmax as $date => $t) {
            $date = (string) $date;
            $p = $rain[$date] ?? null;
            if (! preg_match('/^\d{8}$/', $date) || $t === null || $p === null || $t <= -990 || $p <= -990) {
                continue;
            }
            $byYear[(int) substr($date, 0, 4)][$date] = [(float) $t, (float) $p];
        }

        $out = array_fill_keys(self::NAMES, []);
        foreach ($byYear as $year => $days) {
            $expected = (($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0) ? 366 : 365;
            if (count($days) !== $expected) {
                continue; // incomplete year
            }
            ksort($days);

            $hot = $dry = $run = $longest = 0;
            foreach ($days as [$t, $p]) {
                if ($t >= self::HOT_THRESHOLD) {
                    $hot++;
                }
                if ($p < self::DRY_THRESHOLD) {
                    $dry++;
                    $run++;
                    $longest = max($longest, $run);
                } else {
                    $run = 0;
                }
            }

            $out['hot_days'][$year] = $hot;
            $out['dry_days'][$year] = $dry;
            $out['max_dry_spell'][$year] = $longest;
        }

        foreach ($out as &$series) {
            ksort($series);
        }

        return $out;
    }
}
