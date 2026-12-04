<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Services\FarmIndicators;
use App\Services\NasaPowerService;
use App\Services\PlanPresenter;
use App\Services\RotationPlanner;
use App\Services\SoilMath;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    /**
     * GET /api/plan : the 3 best rotations for this field, with every rejected sequence and its reason.
     *
     * Query: city_id, texture?, ph?, om? (low|medium|high), om_pct? (lab result, overrides om), soil_source
     * (soilgrids|farmer|mixed|none), last?, before? (crop key or "other"), irrigated (0|1), w_soil, w_water,
     * w_stability (0–100). The query string is also the shareable URL of the plan.
     */
    public function plan(Request $request, NasaPowerService $power, FarmIndicators $farm)
    {
        $crops = array_keys(config('crops.crops'));
        $v = $request->validate([
            'city_id' => 'required|integer|exists:cities,id',
            'texture' => ['nullable', Rule::in(SoilMath::TEXTURES)],
            'ph' => 'nullable|numeric|between:3,11',
            'om' => 'nullable|in:low,medium,high',
            'om_pct' => 'nullable|numeric|between:0,20',
            'soil_source' => 'nullable|in:soilgrids,farmer,mixed,none',
            'last' => ['nullable', Rule::in([...$crops, 'other'])],
            'before' => ['nullable', Rule::in([...$crops, 'other'])],
            'irrigated' => 'nullable|boolean',
            'w_soil' => 'nullable|integer|between:0,100',
            'w_water' => 'nullable|integer|between:0,100',
            'w_stability' => 'nullable|integer|between:0,100',
        ]);

        $city = City::findOrFail($v['city_id']);

        try {
            // Database first; a location with no data at all gets one short download attempt per dataset.
            $power->ensureData($city);
            if (! $power->hasSeasonData($city)) {
                $power->syncIndicators($city, $farm, onDemand: true);
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => __('ui.err_api')], 502);
        }

        $profile = $power->seasonProfile($city);
        if (! $profile['season_rain'] || ! $profile['spring_heat_days']) {
            return response()->json(['message' => __('ui.err_plan_data')], 502);
        }

        $omRule = config('crops.soil.organic_matter');
        $om = $v['om'] ?? null;
        if (isset($v['om_pct'])) {
            // A lab result in % organic matter: same class limits as for SoilGrids (via SOC = OM / factor).
            $om = SoilMath::organicMatterClass($v['om_pct'] * 10 / $omRule['factor'], $omRule);
        }

        $texture = $v['texture'] ?? null;
        $ph = isset($v['ph']) ? round((float) $v['ph'], 1) : null;
        $source = ($texture === null && $ph === null) ? 'none' : ($v['soil_source'] ?? 'farmer');
        if ($source === 'none' && ($texture !== null || $ph !== null)) {
            $source = 'farmer';
        }

        $input = [
            'texture' => $texture,
            'ph' => $ph,
            'organic_matter' => $om,
            'soil_source' => $source,
            'history' => [$v['last'] ?? null, $v['before'] ?? null],
            'irrigated' => (bool) ($v['irrigated'] ?? false),
            'weights' => [
                'soil' => (int) ($v['w_soil'] ?? 50),
                'water' => (int) ($v['w_water'] ?? 50),
                'stability' => (int) ($v['w_stability'] ?? 50),
            ],
        ];

        $result = (new RotationPlanner(config('crops')))->plan($input, $profile);

        return response()->json((new PlanPresenter(config('crops')))->present($result, $input, $profile, [
            'id' => $city->id,
            'name' => $city->display_name,
            'lat' => (float) $city->latitude,
            'lon' => (float) $city->longitude,
            'is_preset' => (bool) $city->is_preset,
        ]));
    }
}
