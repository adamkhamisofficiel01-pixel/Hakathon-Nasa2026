<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\ClimateIndicator;
use App\Models\SoilProfile;

/**
 * GET /api/v1/cities : the preset locations (22 cities), with the stored-data flags the client needs to tell the
 * farmer whether a location is ready (database only; NASA and SoilGrids are never called here).
 */
class CityController extends Controller
{
    public function __invoke()
    {
        $cities = City::where('is_preset', true)->orderBy('name')->get();
        $ids = $cities->pluck('id');
        $withClimate = ClimateIndicator::whereIn('city_id', $ids)->where('indicator', 'season_rain')
            ->distinct()->pluck('city_id')->flip();
        $withSoil = SoilProfile::whereIn('city_id', $ids)->whereNotNull('texture_class')->pluck('city_id')->flip();

        return response()->json([
            'cities' => $cities->map(fn (City $c) => [
                'id' => $c->id,
                'name' => $c->display_name,
                'name_fr' => $c->name,
                'name_ar' => $c->name_ar,
                'region' => $c->region,
                'lat' => (float) $c->latitude,
                'lon' => (float) $c->longitude,
                'has_climate' => $withClimate->has($c->id),
                'has_soil' => $withSoil->has($c->id),
            ])->values(),
        ]);
    }
}
