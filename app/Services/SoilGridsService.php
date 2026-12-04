<?php

namespace App\Services;

use App\Models\City;
use App\Models\SoilProfile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * ISRIC SoilGrids v2.0 (250 m, licence CC-BY 4.0): topsoil clay, sand, silt, organic carbon, pH and nitrogen,
 * 0–30 cm depth-weighted, stored in `soil_profiles`. Database first, like NASA: `php artisan soil:sync` fills it
 * before the demo; a web request only fetches for a location with no stored soil (one short attempt).
 *
 * SoilGrids masks urban areas, water and bare rock (all values null). City centres are urban, so when the
 * point itself has no data we try nearby points (≈ 5 km N, E, S, W) and record where the sample was taken.
 * The service is slow (often 5–10 s per call) and rate-limited (fair use ≈ 5 calls per minute).
 */
class SoilGridsService
{
    public const URL = 'https://rest.isric.org/soilgrids/v2.0/properties/query';
    public const SOURCE = 'SoilGrids 250 m';
    /** Offsets (degrees lat, lon) tried in order when the point itself is masked: ≈ 5 km, then ≈ 10 km, N, E, S, W. */
    public const NEARBY = [[0.05, 0], [0, 0.05], [-0.05, 0], [0, -0.05], [0.1, 0], [0, 0.1], [-0.1, 0], [0, -0.1]];

    /**
     * Fetch and store the soil of a city. Tries the point, then nearby points until one has data.
     * Returns the stored profile, or null if SoilGrids has no data anywhere around (nothing is stored then).
     *
     * @param  float|null  $lat,$lon  point to sample (default: the city's coordinates; a field pin passes the clicked point)
     * @param  int  $pause  seconds to wait between two calls (rate limit; 0 in a web request)
     */
    public function sync(City $city, bool $onDemand = false, ?float $lat = null, ?float $lon = null, int $pause = 0): ?SoilProfile
    {
        $lat ??= (float) $city->latitude;
        $lon ??= (float) $city->longitude;
        $points = [[$lat, $lon]];
        if (! $onDemand) {
            foreach (self::NEARBY as [$dLat, $dLon]) {
                $points[] = [$lat + $dLat, $lon + $dLon];
            }
        }

        foreach ($points as $i => [$pLat, $pLon]) {
            if ($i > 0 && $pause > 0) {
                Sleep::sleep($pause);
            }
            $soil = SoilMath::parse($this->fetch($pLat, $pLon, $onDemand));
            if (! SoilMath::hasData($soil)) {
                continue;
            }

            return SoilProfile::updateOrCreate(['city_id' => $city->id], $soil + [
                'texture_class' => SoilMath::textureClass($soil['clay'], $soil['sand'], $soil['silt']),
                'sample_lat' => round($pLat, 4),
                'sample_lon' => round($pLon, 4),
                'source' => self::SOURCE,
                'fetched_at' => now(),
            ]);
        }

        return null;
    }

    /** Raw SoilGrids response for one point. 3 attempts for soil:sync, one ≤ 20 s attempt during a web request. */
    public function fetch(float $lat, float $lon, bool $onDemand = false): array
    {
        $http = Http::connectTimeout(10);
        $http = $onDemand ? $http->timeout(NasaPowerService::ON_DEMAND_TIMEOUT) : $http->timeout(60)->retry(3, 5000);

        // SoilGrids expects repeated keys (property=clay&property=sand…), so the query string is built by hand.
        $query = http_build_query(['lon' => round($lon, 5), 'lat' => round($lat, 5), 'value' => 'mean'])
            . '&' . implode('&', array_map(fn ($p) => 'property=' . $p, SoilMath::PROPERTIES))
            . '&' . implode('&', array_map(fn ($d) => 'depth=' . $d, SoilMath::DEPTHS));

        return $http->get(self::URL . '?' . $query)->throw()->json() ?? [];
    }

    /**
     * Soil of a city as shown in the planner (pre-filled values), or null if none is stored.
     */
    public function present(City $city): ?array
    {
        $p = SoilProfile::where('city_id', $city->id)->first();
        if (! $p || ! $p->texture_class) {
            return null;
        }

        return [
            'texture' => $p->texture_class,
            'texture_group' => SoilMath::textureGroup($p->texture_class),
            'clay' => $p->clay, 'sand' => $p->sand, 'silt' => $p->silt,
            'ph' => $p->ph === null ? null : round($p->ph, 1),
            'soc' => $p->soc,
            'nitrogen' => $p->nitrogen,
            'organic_matter' => $p->soc === null ? null : SoilMath::organicMatterClass($p->soc, config('crops.soil.organic_matter')),
            'om_percent' => $p->soc === null ? null : round($p->soc * config('crops.soil.organic_matter.factor') / 10, 1),
            'sample' => ['lat' => $p->sample_lat, 'lon' => $p->sample_lon],
            'source' => $p->source,
            'fetched_at' => $p->fetched_at?->toDateString(),
        ];
    }
}
