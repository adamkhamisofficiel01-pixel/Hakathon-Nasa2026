<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Active fire detections (NASA FIRMS thermal anomalies) around a point: counts per year within 2 km and 10 km.
 * They include agricultural (stubble) burning; this is NOT a wildfire risk model.
 *
 * Data: the `fire_detections` table, filled by `php artisan fires:import` from the FIRMS Archive Download CSV files
 * (VIIRS S-NPP 375 m 2012 → last full year; MODIS C6.1 1 km 2001–2011 if available). The report never calls FIRMS.
 */
class FireHistoryService
{
    /** Whether fires:import keeps a detection: archive `type` 0 (presumed vegetation fire) or unknown, and not low confidence. */
    public static function keep(?string $type, string $instrument, string $confidence): bool
    {
        if ($type !== null && $type !== '' && (int) $type !== 0) {
            return false; // volcano, static land source (gas flares, industry), offshore
        }
        $min = (int) config('land_check.fire.modis_min_confidence.value', 30);

        return $instrument === 'MODIS' ? (int) $confidence >= $min : strtolower($confidence) !== 'l';
    }

    /** True when at least one detection has been imported. */
    public function hasData(): bool
    {
        return DB::table('fire_detections')->exists();
    }

    /**
     * Counts per year within the given radii (km) of a point, over the years covered by the imported files of each
     * instrument (first to last detection date; a covered year with no detection nearby counts 0). Null when nothing
     * has been imported.
     *
     * @param  list<int>  $radii
     * @return array{years: array<int, array<int, int>>, from: int, to: int, instruments: list<string>}|null
     */
    public function around(float $lat, float $lon, array $radii = [2, 10]): ?array
    {
        $cover = DB::table('fire_detections')
            ->selectRaw('instrument, MIN(acq_date) AS first, MAX(acq_date) AS last')
            ->groupBy('instrument')->get();
        if ($cover->isEmpty()) {
            return null;
        }
        // Years covered by at least one instrument's imported files (gaps between MODIS and VIIRS are not counted as 0).
        $covered = [];
        foreach ($cover as $c) {
            for ($y = (int) substr($c->first, 0, 4); $y <= (int) substr($c->last, 0, 4); $y++) {
                $covered[$y] = true;
            }
        }
        ksort($covered);
        $from = array_key_first($covered);
        $to = array_key_last($covered);

        $max = max($radii);
        $dLat = $max / 111.32;
        $dLon = $max / (111.32 * max(0.01, cos(deg2rad($lat))));
        $rows = DB::table('fire_detections')
            ->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('longitude', [$lon - $dLon, $lon + $dLon])
            ->get(['latitude', 'longitude', 'acq_date']);

        $years = [];
        foreach (array_keys($covered) as $y) {
            $years[$y] = array_fill_keys($radii, 0);
        }
        foreach ($rows as $r) {
            $km = FieldLocator::distanceKm($lat, $lon, (float) $r->latitude, (float) $r->longitude);
            $y = (int) substr((string) $r->acq_date, 0, 4);
            foreach ($radii as $radius) {
                if ($km <= $radius && isset($years[$y])) {
                    $years[$y][$radius]++;
                }
            }
        }

        return ['years' => $years, 'from' => $from, 'to' => $to, 'instruments' => $cover->pluck('instrument')->sort()->values()->all()];
    }
}
