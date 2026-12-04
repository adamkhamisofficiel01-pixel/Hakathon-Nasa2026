<?php

namespace App\Services;

use App\Models\City;
use App\Models\SoilProfile;
use App\Models\TerrainProfile;
use Illuminate\Support\Facades\Http;

/**
 * Elevation and slope of a location from NASA SRTM (1 arc-second, ~30 m) through the public Open Topo Data API
 * (https://www.opentopodata.org/, dataset srtm30m). Credit: NASA SRTM / Open Topo Data.
 *
 * One request per location: a 3×3 grid at ~30 m spacing around the sample point (9 of the 100 locations allowed per
 * request). Public limits checked on 2026-11-14: max 100 locations per request, 1 call per second, 1,000 calls per
 * day. Database first: a stored profile is always served; a new point gets one attempt of ≤ 15 s during a web request.
 * The sample point is the SoilGrids sample point when there is one (the farmland whose soil is shown), else the
 * location itself.
 */
class TerrainService
{
    public const URL = 'https://api.opentopodata.org/v1/srtm30m';
    public const SOURCE = 'NASA SRTM 30 m (Open Topo Data)';
    public const SPACING_M = 30.0;
    public const ON_DEMAND_TIMEOUT = 15;

    /** Fetch and store the terrain of a location. Throws when Open Topo Data cannot be reached or answers an error. */
    public function sync(City $city, bool $onDemand = false): TerrainProfile
    {
        [$lat, $lon] = $this->samplePoint($city);
        $grid = self::grid($lat, $lon);

        $http = Http::withOptions(['force_ip_resolve' => 'v4'])->connectTimeout(10)->acceptJson();
        $http = $onDemand ? $http->timeout(self::ON_DEMAND_TIMEOUT) : $http->timeout(30)->retry(2, 1500);
        $json = $http->get(self::URL, [
            'locations' => implode('|', array_map(fn ($p) => sprintf('%.6f,%.6f', $p[0], $p[1]), $grid['points'])),
        ])->throw()->json();

        if (($json['status'] ?? null) !== 'OK' || count($json['results'] ?? []) !== 9) {
            throw new \RuntimeException('Open Topo Data: ' . ($json['error'] ?? 'unexpected answer'));
        }
        $z = array_map(fn ($r) => $r['elevation'] === null ? null : (float) $r['elevation'], $json['results']);
        $slope = self::slopeFromGrid([array_slice($z, 0, 3), array_slice($z, 3, 3), array_slice($z, 6, 3)], $grid['dx'], $grid['dy']);

        return TerrainProfile::updateOrCreate(['city_id' => $city->id], [
            'sample_lat' => $lat, 'sample_lon' => $lon,
            'elevation' => $z[4], 'slope_pct' => $slope === null ? null : round($slope, 1),
            'source' => self::SOURCE, 'fetched_at' => now(),
        ]);
    }

    /** Stored terrain of a location (null if none or without a slope). */
    public function present(City $city): ?array
    {
        $t = TerrainProfile::where('city_id', $city->id)->first();
        if (! $t || $t->slope_pct === null) {
            return null;
        }

        return [
            'elevation' => $t->elevation === null ? null : round($t->elevation),
            'slope_pct' => $t->slope_pct,
            'sample' => ['lat' => $t->sample_lat, 'lon' => $t->sample_lon],
            'source' => $t->source,
            'fetched_at' => $t->fetched_at?->toDateString(),
        ];
    }

    /** @return array{0: float, 1: float} */
    private function samplePoint(City $city): array
    {
        $soil = SoilProfile::where('city_id', $city->id)->first();
        if ($soil && $soil->sample_lat !== null && $soil->sample_lon !== null) {
            return [(float) $soil->sample_lat, (float) $soil->sample_lon];
        }

        return [(float) $city->latitude, (float) $city->longitude];
    }

    /**
     * 3×3 grid of points, row by row from north to south and west to east, SPACING_M apart.
     *
     * @return array{points: list<array{0: float, 1: float}>, dx: float, dy: float}  dx, dy in metres
     */
    public static function grid(float $lat, float $lon): array
    {
        $dLat = self::SPACING_M / 111320;
        $dLon = self::SPACING_M / (111320 * cos(deg2rad($lat)));
        $points = [];
        foreach ([1, 0, -1] as $r) {
            foreach ([-1, 0, 1] as $c) {
                $points[] = [round($lat + $r * $dLat, 6), round($lon + $c * $dLon, 6)];
            }
        }

        return ['points' => $points, 'dx' => self::SPACING_M, 'dy' => self::SPACING_M];
    }

    /**
     * Slope (%) at the centre of a 3×3 elevation grid [[a, b, c], [d, e, f], [g, h, i]] (north row first),
     * Horn (1981) weighted finite differences — the method of most GIS slope tools. Null if a cell is missing.
     */
    public static function slopeFromGrid(array $z, float $dx, float $dy): ?float
    {
        foreach ($z as $row) {
            foreach ($row as $v) {
                if ($v === null) {
                    return null;
                }
            }
        }
        [[$a, $b, $c], [$d, , $f], [$g, $h, $i]] = $z;
        $dzdx = (($c + 2 * $f + $i) - ($a + 2 * $d + $g)) / (8 * $dx);
        $dzdy = (($a + 2 * $b + $c) - ($g + 2 * $h + $i)) / (8 * $dy);

        return 100 * sqrt($dzdx ** 2 + $dzdy ** 2);
    }
}
