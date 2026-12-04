<?php

namespace App\Services;

use App\Models\City;

/**
 * A farmer's field as a location (pure geometry + lookup, no network).
 *
 * NASA POWER data come from the MERRA-2 grid: 0.5° of latitude × 0.625° of longitude, with cell centres on
 * multiples of 0.5 and 0.625. A clicked point is snapped to its cell centre and stored as a `cities` row with
 * is_preset = false, so two fields in the same cell share one download.
 */
class FieldLocator
{
    public const LAT_STEP = 0.5;
    public const LON_STEP = 0.625;

    /**
     * Bounding box accepted for a field: Morocco, including its southern provinces.
     * Generous on purpose (a box, not a border); checked server-side.
     */
    public const BOUNDS = ['lat_min' => 20.7, 'lat_max' => 36.0, 'lon_min' => -17.2, 'lon_max' => -0.9];

    /** @return array{0: float, 1: float} [lat, lon] of the POWER grid cell centre containing the point */
    public static function snap(float $lat, float $lon): array
    {
        return [
            round(round($lat / self::LAT_STEP) * self::LAT_STEP, 4),
            round(round($lon / self::LON_STEP) * self::LON_STEP, 4),
        ];
    }

    public static function inBounds(float $lat, float $lon): bool
    {
        $b = self::BOUNDS;

        return $lat >= $b['lat_min'] && $lat <= $b['lat_max'] && $lon >= $b['lon_min'] && $lon <= $b['lon_max'];
    }

    /** Stored name of a field cell, e.g. "Point 31.50, -8.13" (shown translated, see City::display_name). */
    public static function pointName(float $lat, float $lon): string
    {
        return sprintf('Point %.2f, %.2f', round($lat, 2), round($lon, 2));
    }

    /** The existing row for this grid cell, or a new (unsaved) one. */
    public function cellFor(float $lat, float $lon): City
    {
        [$sLat, $sLon] = self::snap($lat, $lon);

        return City::where('is_preset', false)
            ->whereBetween('latitude', [$sLat - 0.001, $sLat + 0.001])
            ->whereBetween('longitude', [$sLon - 0.001, $sLon + 0.001])
            ->first()
            ?? new City(['name' => self::pointName($sLat, $sLon), 'latitude' => $sLat, 'longitude' => $sLon, 'is_preset' => false]);
    }

    /** Nearest preset city (great-circle distance), used as a fallback when a field's data cannot be fetched. */
    public function nearestPreset(float $lat, float $lon): ?City
    {
        return City::where('is_preset', true)->get()
            ->sortBy(fn (City $c) => self::distanceKm($lat, $lon, (float) $c->latitude, (float) $c->longitude))
            ->first();
    }

    public static function distanceKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }
}
