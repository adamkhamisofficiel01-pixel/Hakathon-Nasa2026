<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\SoilProfile;
use App\Models\TerrainProfile;
use App\Services\FarmIndicators;
use App\Services\FieldLocator;
use App\Services\FireHistoryService;
use App\Services\LandCheckService;
use App\Services\NasaPowerService;
use App\Services\RotationPlanner;
use App\Services\SoilGridsService;
use App\Services\TerrainService;
use App\Services\VegetationService;
use App\Services\TrendAnalyzer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * "Land check before buying": a one-page agricultural screening of a location (secondary tool; the rotation
 * planner stays the main product). Step 1 reuses the planner's field picker (GET /api/location, POST /api/field);
 * the report is rendered by GET /land-check?city_id=&ha=&irrigated= (also the shareable URL) and by
 * GET /api/land-check (same query, JSON). Database first: a missing source makes its section "not assessed".
 */
class LandCheckController extends Controller
{
    public function __construct(
        private NasaPowerService $power,
        private SoilGridsService $soil,
        private FarmIndicators $farm,
        private TrendAnalyzer $analyzer,
        private TerrainService $terrain,
        private FireHistoryService $fires,
        private VegetationService $vegetation,
    ) {}

    /** The farmland point of the report: where slope was measured, else the soil sample, else the location. */
    private function samplePoint(City $city, ?array $soil, ?array $terrain): array
    {
        foreach ([$terrain['sample'] ?? null, $soil['sample'] ?? null] as $p) {
            if ($p && $p['lat'] !== null && $p['lon'] !== null) {
                return [(float) $p['lat'], (float) $p['lon']];
            }
        }

        return [(float) $city->latitude, (float) $city->longitude];
    }

    /** GET /land-check : the form, and the report when the query holds a location. */
    public function page(Request $request)
    {
        $cities = City::where('is_preset', true)->orWhere('id', $request->integer('city_id'))
            ->orderBy('is_preset')->orderBy('name')->get();
        $data = ['cities' => $cities, 'selected' => $request->integer('city_id') ?: null, 'report' => null,
            'ha' => $request->input('ha', 1), 'irrigated' => $request->boolean('irrigated')];

        if (! $request->hasAny(['city_id', 'lat'])) {
            return view('land-check', $data);
        }

        $v = Validator::make($request->query(), $this->rules());
        $this->checkBounds($v);
        if ($v->fails()) {
            return response()->view('land-check', $data + ['errors' => $this->bag($v->errors())], 422);
        }

        $city = $this->location($v->validated());
        if (! $city) {
            return response()->view('land-check', $data + ['errors' => $this->bag($v->errors()->add('lat', __('ui.err_api')))], 502);
        }

        return view('land-check', array_merge($data, [
            'selected' => $city->id,
            'cities' => $cities->contains('id', $city->id) ? $cities : $cities->prepend($city),
        ], $this->build($city, $v->validated())));
    }

    /** GET /api/land-check : the report as JSON (codes and numbers; labels in the current language). */
    public function api(Request $request)
    {
        $v = Validator::make($request->query(), $this->rules());
        $this->checkBounds($v);
        $valid = $v->validate();

        $city = $this->location($valid);
        if (! $city) {
            return response()->json(['message' => __('ui.err_api')], 502);
        }

        $out = $this->build($city, $valid);
        $r = $out['report'];

        return response()->json([
            'location' => $out['location'],
            'query' => $out['query'],
            'report' => $r,
            'labels' => [
                'class' => $r['summary']['class'] ? __('ui.lc_class_' . $r['summary']['class']) : __('ui.lc_not_assessed'),
                'limiting' => $r['summary']['limiting'] ? __('ui.lc_f_' . $r['summary']['limiting']) : null,
                'confidence' => __('ui.lc_conf_' . $r['summary']['confidence']['level']),
            ],
            'planner_url' => $out['planner_url'],
        ]);
    }

    private function bag(\Illuminate\Support\MessageBag $m): \Illuminate\Support\ViewErrorBag
    {
        return (new \Illuminate\Support\ViewErrorBag)->put("default", $m);
    }

    private function rules(): array
    {
        $ha = config('land_check.hectares');

        return [
            'city_id' => 'required_without:lat|integer|exists:cities,id',
            'lat' => 'required_without:city_id|numeric|between:-90,90',
            'lon' => 'required_with:lat|numeric|between:-180,180',
            'ha' => "required|numeric|between:{$ha['min']},{$ha['max']}",
            'irrigated' => 'nullable|boolean',
        ];
    }

    /** Same Morocco box as the planner's field picker. */
    private function checkBounds($v): void
    {
        $v->after(function ($v) {
            $d = $v->getData();
            if (isset($d['lat'], $d['lon']) && is_numeric($d['lat']) && is_numeric($d['lon'])
                && ! FieldLocator::inBounds((float) $d['lat'], (float) $d['lon'])) {
                $v->errors()->add('lat', __('ui.err_bounds'));
            }
        });
    }

    /**
     * The NASA grid cell of the query: a stored city, or the cell of a lat/lon (created and filled like a planner
     * field, one short download attempt per source). Null when a new point cannot get any climate data.
     */
    private function location(array $v): ?City
    {
        if (isset($v['city_id'])) {
            return City::find($v['city_id']);
        }

        @set_time_limit(90);
        $lat = (float) $v['lat'];
        $lon = (float) $v['lon'];
        $city = app(FieldLocator::class)->cellFor($lat, $lon);
        if (! $city->exists) {
            $city->save();
            try {
                $this->ensureClimate($city);
            } catch (\Throwable $e) {
                report($e);
                $city->delete();

                return null;
            }
        }
        if (! SoilProfile::where('city_id', $city->id)->exists()) {
            try {
                $this->soil->sync($city, onDemand: true, lat: $lat, lon: $lon);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $city;
    }

    private function ensureClimate(City $city): void
    {
        $this->power->ensureData($city);
        if (! $this->power->hasSeasonData($city)) {
            $this->power->syncIndicators($city, $this->farm, onDemand: true);
        }
    }

    /** Gather the outputs of the existing services and aggregate them with LandCheckService. */
    private function build(City $city, array $v): array
    {
        $irrigated = (bool) ($v['irrigated'] ?? false);
        $ha = round((float) $v['ha'], 2);
        $missing = [];

        // Climate: stored data first; one short download attempt when the cell has none.
        $profile = [];
        $temperature = null;
        try {
            $this->ensureClimate($city);
        } catch (\Throwable $e) {
            report($e);
        }
        if ($this->power->hasSeasonData($city)) {
            $profile = $this->power->seasonProfile($city);
            if (! $profile['season_rain'] || ! $profile['spring_heat_days']) {
                $profile = [];
            }
        }
        $series = $this->power->series($city, allowFetch: false);
        if (count($series['temperature']) >= 10) {
            $temperature = ['analysis' => $this->analyzer->analyze($series['temperature']), 'series' => $series['temperature']];
        }

        $soil = $this->soil->present($city);

        // Terrain: stored first; a new location gets one attempt (≤ 15 s). Open Topo Data down or over its limit → "not assessed".
        $terrain = $this->terrain->present($city);
        if (! $terrain && ! TerrainProfile::where('city_id', $city->id)->exists()) {
            try {
                $this->terrain->sync($city, onDemand: true);
                $terrain = $this->terrain->present($city);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // The planner, called as is: neutral priorities, no previous crop, soil from SoilGrids.
        $plans = null;
        if ($profile) {
            $planner = new RotationPlanner(config('crops'));
            $input = [
                'texture' => $soil['texture'] ?? null,
                'ph' => $soil['ph'] ?? null,
                'organic_matter' => $soil['organic_matter'] ?? null,
                'soil_source' => $soil ? 'soilgrids' : 'none',
                'history' => [null, null],
                'weights' => ['soil' => 50, 'water' => 50, 'stability' => 50],
            ];
            $plans = [
                'rainfed' => $planner->plan($input + ['irrigated' => false], $profile),
                'irrigated' => $planner->plan($input + ['irrigated' => true], $profile),
            ];
        }

        $near = $city->is_preset ? null : app(FieldLocator::class)->nearestPreset((float) $city->latitude, (float) $city->longitude);
        $distance = $near ? FieldLocator::distanceKm((float) $city->latitude, (float) $city->longitude, (float) $near->latitude, (float) $near->longitude) : null;

        $report = (new LandCheckService(config('land_check'), config('crops')))->report([
            'soil' => $soil,
            'profile' => $profile,
            'temperature' => $temperature,
            'plans' => $plans,
            'irrigated' => $irrigated,
            'hectares' => $ha,
            'location' => ['is_preset' => (bool) $city->is_preset, 'distance_km' => $distance],
            'missing' => $missing,
            // Water: stored monthly inputs of the FAO-56 balance, and heavy-rain days (daily rain ≥ 30 mm).
            'water_inputs' => $profile ? $this->power->waterInputs($city) : null,
            'lat' => (float) $city->latitude,
            'heavy_rain' => $this->power->indicators($city)['heavy_rain_days'] ?? [],
            'terrain' => $terrain,
            // FIRMS detections around the same point as soil and slope (database only; empty table → not assessed).
            'fire' => $this->fires->around(...$this->samplePoint($city, $soil, $terrain)),
            // NDVI history: database only (vegetation:sync fetches it; too slow for a web request).
            'vegetation' => $this->vegetation->stored($city),
        ]);

        $query = ['city_id' => $city->id, 'ha' => $ha + 0, 'irrigated' => $irrigated ? 1 : 0];

        return [
            'report' => $report,
            'location' => [
                'id' => $city->id,
                'name' => $city->display_name,
                'lat' => (float) $city->latitude,
                'lon' => (float) $city->longitude,
                'is_preset' => (bool) $city->is_preset,
                'nearest_preset' => $near?->display_name,
                'distance_km' => $distance === null ? null : round($distance),
            ],
            'query' => $query,
            'share_url' => route('land-check', $query),
            'planner_url' => route('planner', ['city' => $city->id]),
            'ha' => $ha + 0,
            'irrigated' => $irrigated,
        ];
    }
}
