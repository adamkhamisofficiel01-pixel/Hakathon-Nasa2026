<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\SoilProfile;
use App\Services\FarmIndicators;
use App\Services\FieldLocator;
use App\Services\NasaPowerService;
use App\Services\SoilGridsService;
use Illuminate\Http\Request;

/**
 * Step 1 of the planner: the field. Either a preset city (GET /api/location) or a pin dropped on the map
 * (POST /api/field). Both return the location and its stored soil, so step 2 can be pre-filled.
 */
class FieldController extends Controller
{
    public function __construct(
        private NasaPowerService $power,
        private SoilGridsService $soil,
        private FarmIndicators $farm,
    ) {}

    /** GET /api/location?city_id= : a preset city (or a field already created) and its stored soil. */
    public function location(Request $request)
    {
        $v = $request->validate(['city_id' => 'required|integer|exists:cities,id']);
        $city = City::findOrFail($v['city_id']);

        try {
            $this->ensureClimate($city);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => __('ui.err_api')], 502);
        }

        return response()->json($this->payload($city));
    }

    /**
     * POST /api/field {lat, lon}: the farmer's own field. The point must be inside the Morocco box; it is snapped
     * to the NASA POWER grid cell, stored as a non-preset city, and its NASA data (monthly + daily) and soil
     * (SoilGrids, at the clicked point) are fetched if not stored yet. That can take 20–40 s. If NASA cannot be
     * reached, the nearest preset city is returned instead, with a notice. Throttled to 10 per minute per IP.
     */
    public function field(Request $request, FieldLocator $locator)
    {
        $v = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lon' => 'required|numeric|between:-180,180',
        ]);
        $lat = (float) $v['lat'];
        $lon = (float) $v['lon'];

        if (! FieldLocator::inBounds($lat, $lon)) {
            return response()->json([
                'message' => __('ui.err_bounds'),
                'errors' => ['lat' => [__('ui.err_bounds')]],
            ], 422);
        }

        // Up to three on-demand downloads of ≤ 20 s each (NASA monthly, NASA daily, SoilGrids).
        @set_time_limit(90);

        $city = $locator->cellFor($lat, $lon);
        $isNew = ! $city->exists;
        $city->save();

        try {
            $this->ensureClimate($city);
        } catch (\Throwable $e) {
            report($e);
            if ($isNew && ! $this->power->hasSeasonData($city)) {
                $city->delete(); // nothing useful stored for this cell: do not keep an empty row
            }

            $near = $locator->nearestPreset($lat, $lon);
            if (! $near || ! $this->power->hasSeasonData($near)) {
                return response()->json(['message' => __('ui.err_api')], 502);
            }

            return response()->json(array_merge($this->payload($near), [
                'fallback' => ['notice' => __('ui.field_fallback', ['city' => $near->display_name])],
            ]));
        }

        // Soil at the clicked point (the field itself, not the grid centre). Optional: the farmer can enter it.
        if (! SoilProfile::where('city_id', $city->id)->exists()) {
            try {
                $this->soil->sync($city, onDemand: true, lat: $lat, lon: $lon);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json($this->payload($city));
    }

    /** Monthly + daily NASA data for this location (database first; one short attempt each if missing). */
    private function ensureClimate(City $city): void
    {
        $this->power->ensureData($city);
        if (! $this->power->hasSeasonData($city)) {
            $this->power->syncIndicators($city, $this->farm, onDemand: true);
        }
    }

    private function payload(City $city): array
    {
        return [
            'city' => [
                'id' => $city->id,
                'name' => $city->display_name,
                'lat' => (float) $city->latitude,
                'lon' => (float) $city->longitude,
                'is_preset' => (bool) $city->is_preset,
            ],
            'soil' => $this->soil->present($city),
            'fallback' => null,
        ];
    }
}
