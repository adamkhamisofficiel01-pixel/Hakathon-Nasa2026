<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\TerrainProfile;
use App\Services\FieldLocator;
use App\Services\FireHistoryService;
use App\Services\LandCheckService;
use App\Services\NasaPowerService;
use App\Services\SiteScreeningService;
use App\Services\SoilGridsService;
use App\Services\TerrainService;
use App\Services\TrendAnalyzer;
use App\Services\VegetationService;
use Illuminate\Http\Request;

/**
 * GET /api/v1/site-screening?city_id=&ha= : preliminary environmental screening of a site before a construction
 * project (real estate). A new map point is created first with POST /api/v1/field, exactly like the land check.
 * Database first: only the terrain is fetched once when missing (Open Topo Data, ≤ 15 s), as the land check does.
 * Never a construction score, never "safe": see SiteScreeningService.
 */
class SiteScreeningController extends Controller
{
    public function __invoke(
        Request $request,
        NasaPowerService $power,
        SoilGridsService $soil,
        TerrainService $terrain,
        FireHistoryService $fires,
        VegetationService $vegetation,
        TrendAnalyzer $analyzer,
    ) {
        $ha = config('land_check.hectares');
        $v = $request->validate([
            'city_id' => 'required|integer|exists:cities,id',
            'ha' => "required|numeric|between:{$ha['min']},{$ha['max']}",
        ]);
        $city = City::findOrFail($v['city_id']);

        $soilData = $soil->present($city);

        $terrainData = $terrain->present($city);
        if (! $terrainData && ! TerrainProfile::where('city_id', $city->id)->exists()) {
            try {
                $terrain->sync($city, onDemand: true);
                $terrainData = $terrain->present($city);
            } catch (\Throwable $e) {
                report($e); // Open Topo Data down or over its limit: relief is "not assessed"
            }
        }

        $series = $power->series($city, allowFetch: false);
        $temperature = count($series['temperature']) >= 10
            ? ['analysis' => $analyzer->analyze($series['temperature']), 'series' => $series['temperature']]
            : null;

        // Fire and vegetation around the same farmland point as soil and slope (database only).
        $point = $this->samplePoint($city, $soilData, $terrainData);

        $service = new SiteScreeningService(new LandCheckService(config('land_check'), config('crops')));
        $screening = $service->screen([
            'soil' => $soilData,
            'terrain' => $terrainData,
            'heavy_rain' => $power->indicators($city)['heavy_rain_days'] ?? [],
            'temperature' => $temperature,
            'vegetation' => $vegetation->stored($city),
            'fire' => $fires->around(...$point),
        ]);

        $near = $city->is_preset ? null : app(FieldLocator::class)->nearestPreset((float) $city->latitude, (float) $city->longitude);

        return response()->json([
            'location' => [
                'id' => $city->id,
                'name' => $city->display_name,
                'region' => $city->region,
                'lat' => (float) $city->latitude,
                'lon' => (float) $city->longitude,
                'is_preset' => (bool) $city->is_preset,
                'nearest_preset' => $near?->display_name,
                // The NASA POWER cell the climate figures describe (real grid, ≈ 50 km).
                'climate_cell' => [
                    'lat_step' => FieldLocator::LAT_STEP,
                    'lon_step' => FieldLocator::LON_STEP,
                ],
            ],
            'query' => ['city_id' => $city->id, 'ha' => round((float) $v['ha'], 2) + 0],
        ] + $screening);
    }

    /** Same farmland point as the land check: slope sample, else soil sample, else the location. */
    private function samplePoint(City $city, ?array $soil, ?array $terrain): array
    {
        foreach ([$terrain['sample'] ?? null, $soil['sample'] ?? null] as $p) {
            if ($p && $p['lat'] !== null && $p['lon'] !== null) {
                return [(float) $p['lat'], (float) $p['lon']];
            }
        }

        return [(float) $city->latitude, (float) $city->longitude];
    }
}
