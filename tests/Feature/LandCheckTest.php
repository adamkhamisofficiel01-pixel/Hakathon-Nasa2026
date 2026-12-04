<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\ClimateIndicator;
use App\Models\SoilProfile;
use App\Services\NasaPowerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** "Land check before buying": GET /land-check (page + shareable URL) and GET /api/land-check. */
class LandCheckTest extends TestCase
{
    use FakesNasa, FakesSoilGrids, RefreshDatabase;

    private bool $nasaDown = false;
    private bool $soilDown = false;

    protected function setUp(): void
    {
        parent::setUp();

        // One switchable fake for both services, built from saved real responses. No real network call.
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'power.larc.nasa.gov')) {
                return $this->nasaDown
                    ? Http::response('Service Unavailable', 503)
                    : Http::response($this->fixture(str_contains($url, '/monthly/')
                        ? 'power_monthly_agadir_1981_2026.json' : 'power_daily_agadir_1981_1990.json'));
            }
            if (str_contains($url, 'rest.isric.org')) {
                return $this->soilDown
                    ? Http::response('Service Unavailable', 503)
                    : Http::response($this->soilFixture('soilgrids_marrakech_north_5km.json'));
            }
        });
    }

    private function sent(string $host): int
    {
        return count(Http::recorded(fn (Request $r) => str_contains($r->url(), $host)));
    }

    /** Agadir with its real monthly record, 45 seasons of season indicators and a stored SoilGrids profile. */
    private function readyCity(): City
    {
        $city = City::create(['name' => 'Agadir', 'name_ar' => 'أكادير', 'region' => 'Souss-Massa', 'latitude' => 30.4278, 'longitude' => -9.5981]);
        app(NasaPowerService::class)->sync($city);

        $rows = [];
        foreach (range(1982, 2026) as $i => $y) {
            foreach ([
                'season_rain' => 220 + ($i % 4) * 60,
                'spring_heat_days' => 6 + intdiv($i, 5),
                'frost_days' => 0,
                'season_dry_spell' => 25 + ($i % 3) * 5,
            ] as $name => $value) {
                $rows[] = ['city_id' => $city->id, 'year' => $y, 'indicator' => $name, 'value' => $value, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        ClimateIndicator::insert($rows);

        SoilProfile::create(['city_id' => $city->id, 'clay' => 24, 'sand' => 48, 'silt' => 28, 'soc' => 7.5, 'ph' => 8.1,
            'nitrogen' => 0.9, 'texture_class' => 'loam', 'sample_lat' => 30.43, 'sample_lon' => -9.60,
            'source' => 'SoilGrids 250 m', 'fetched_at' => now()]);

        return $city;
    }

    public function test_page_and_api_render_the_report_in_all_three_locales(): void
    {
        $city = $this->readyCity();

        foreach (['fr', 'ar', 'ary'] as $loc) {
            $page = $this->withSession(['locale' => $loc])->get("/legacy/land-check?city_id={$city->id}&ha=5&irrigated=0")->assertOk();
            $page->assertSee(__('ui.lc_report_title', [], $loc))
                ->assertSee(__('ui.lc_groundwater', [], $loc))           // mandatory warning
                ->assertSee(__('ui.lc_cannot_salinity', [], $loc))       // limits always shown
                ->assertSee(__('ui.lc_check_abh', [], $loc))
                ->assertSee(__('ui.lc_risk_flood_method', [], $loc))
                ->assertSee(__('ui.lc_disclaimer', [], $loc));

            $api = $this->withSession(['locale' => $loc])->getJson("/api/land-check?city_id={$city->id}&ha=5")->assertOk();
            $api->assertJsonPath('report.mode', 'rainfed')
                ->assertJsonCount(13, 'report.crops')
                ->assertJsonCount(3, 'report.rotations')
                ->assertJsonPath('report.not_assessed', ['terrain', 'fire', 'irrigation']) // no daily means stored here
                ->assertJsonPath('labels.class', __('ui.lc_class_' . $api->json('report.summary.class'), [], $loc));
            $this->assertNotNull($api->json('report.water.drought'));
            $this->assertSame('loam', $api->json('report.soil.texture'));
        }

        $this->assertSame(0, $this->sent('rest.isric.org')); // stored soil: SoilGrids is never called
    }

    public function test_validation_rejects_hectares_out_of_range_and_points_outside_morocco(): void
    {
        $city = $this->readyCity();

        $this->getJson("/api/land-check?city_id={$city->id}&ha=5000")->assertStatus(422)->assertJsonValidationErrors('ha');
        $this->getJson("/api/land-check?city_id={$city->id}&ha=0.05")->assertStatus(422)->assertJsonValidationErrors('ha');
        $this->getJson("/api/land-check?city_id={$city->id}")->assertStatus(422)->assertJsonValidationErrors('ha');

        $this->withSession(['locale' => 'ary'])->getJson('/api/land-check?lat=40&lon=2&ha=3')
            ->assertStatus(422)
            ->assertJsonPath('errors.lat.0', __('ui.err_bounds', [], 'ary'));

        $this->withSession(['locale' => 'fr'])->get('/legacy/land-check?lat=40&lon=2&ha=3')
            ->assertStatus(422)->assertSee(__('ui.err_bounds', [], 'fr'));
        $this->assertSame(1, $this->sent('power.larc.nasa.gov')); // only the monthly sync of readyCity(): rejected queries fetch nothing
    }

    public function test_nasa_down_still_renders_the_report_with_climate_not_assessed(): void
    {
        $this->nasaDown = true;
        $city = City::create(['name' => 'Errachidia', 'latitude' => 31.93, 'longitude' => -4.42]); // nothing stored

        $this->getJson("/api/land-check?city_id={$city->id}&ha=2")
            ->assertOk()
            ->assertJsonPath('report.summary.class', null)
            ->assertJsonPath('report.crops', [])
            ->assertJsonPath('report.water.drought', null)
            ->assertJsonPath('report.not_assessed', ['terrain', 'fire', 'soil', 'climate', 'irrigation']);

        $this->get("/legacy/land-check?city_id={$city->id}&ha=2")->assertOk()
            ->assertSee(__('ui.lc_no_climate'))
            ->assertSee(__('ui.lc_groundwater'));
    }

    public function test_soilgrids_down_still_renders_the_report_with_soil_not_assessed(): void
    {
        $this->soilDown = true;

        $res = $this->getJson('/api/land-check?lat=31.62&lon=-8.10&ha=3')->assertOk();

        $res->assertJsonPath('report.soil', null)->assertJsonPath('location.is_preset', false);
        $this->assertContains('soil', $res->json('report.not_assessed'));
        $this->assertSame('soil_missing', $res->json('report.summary.confidence.reasons.0.code'));
        $this->assertSame(1, $this->sent('rest.isric.org')); // one attempt only
    }

    public function test_the_shareable_url_round_trips(): void
    {
        $city = $this->readyCity();

        $api = $this->getJson("/api/land-check?city_id={$city->id}&ha=12.5&irrigated=1")->assertOk();
        $api->assertJsonPath('query', ['city_id' => $city->id, 'ha' => 12.5, 'irrigated' => 1])
            ->assertJsonPath('report.mode', 'irrigated')
            ->assertJsonPath('report.hectares', 12.5);

        $url = route('land-check', $api->json('query'));
        $page = $this->get($url)->assertOk();
        $page->assertSee('data-url="' . e($url) . '"', false)
            ->assertSee(__('ui.lc_class_' . $api->json('report.summary.class')))
            ->assertSee(route('planner', ['city' => $city->id]), false);

        // Same query → same report.
        $this->assertSame($api->json('report'), $this->getJson('/api/land-check?' . http_build_query($api->json('query')))->json('report'));
    }

    public function test_entry_points_stay_discreet_and_the_planner_keeps_its_picker(): void
    {
        $home = $this->get('/legacy')->assertOk()->getContent();
        $this->assertGreaterThan(strpos($home, 'door-planner'), strpos($home, 'class="side-tool"')); // below the planner door
        $this->assertStringNotContainsString(route('land-check'), substr($home, 0, strpos($home, '</nav>'))); // not in the navigation

        // The land check form shows the same map picker (its fieldsets need the .step block layout, else the map is 2 px wide).
        $this->get('/legacy/land-check')->assertOk()
            ->assertSee('id="field-map"', false)
            ->assertSee('<fieldset class="panel step">', false);

        $this->get('/legacy/planner')->assertOk()
            ->assertSee('id="field-map"', false)
            ->assertSee('js/field-picker.js', false)
            ->assertSee(__('ui.lc_planner_line'));
    }

    public function test_no_land_check_string_talks_about_investment_profit_or_price(): void
    {
        foreach (['fr', 'ar', 'ary'] as $loc) {
            $strings = array_filter(require lang_path("$loc/ui.php"), fn ($k) => str_starts_with($k, 'lc_'), ARRAY_FILTER_USE_KEY);
            $this->assertNotEmpty($strings);
            foreach ($strings as $key => $text) {
                $this->assertDoesNotMatchRegularExpression('/invest|profit|rentab|price|\bprix\b|valeur/i', $text, "$loc.$key");
            }
        }
    }
    public function test_climate_sync_stores_the_et0_inputs_elevation_daily_means_and_heavy_rain(): void
    {
        $city = City::create(['name' => 'Agadir', 'latitude' => 30.4278, 'longitude' => -9.5981]);
        $power = app(NasaPowerService::class);
        $power->sync($city);
        $power->syncIndicators($city, app(\App\Services\FarmIndicators::class));

        // The request asks for the new monthly parameters.
        $monthly = Http::recorded(fn (Request $r) => str_contains($r->url(), '/monthly/'))->first()[0];
        foreach (['RH2M', 'WS2M', 'ALLSKY_SFC_SW_DWN'] as $p) {
            $this->assertStringContainsString($p, urldecode($monthly->url()));
        }
        $this->assertSame(358.4, $city->fresh()->power_elevation);            // geometry z of the saved response

        $water = $power->waterInputs($city);
        $this->assertCount(120, $water['monthly']['T2M_MAX_AVG']);              // 1981–1990, from the daily fixture
        $this->assertCount(120, $water['monthly']['T2M_MIN_AVG']);
        $this->assertSame(14.0, array_sum($power->indicators($city)['heavy_rain_days'])); // 14 days ≥ 30 mm in 1981–1990
        $this->assertSame([], $water['monthly']['RH2M']);                     // not in the 2026-11-14 fixture
    }

    public function test_report_shows_the_irrigation_need_as_a_range_in_cubic_metres(): void
    {
        $city = $this->readyCity();
        $city->forceFill(['power_elevation' => 360])->save();
        $rows = [];
        foreach (range(1990, 2025) as $y) {
            for ($m = 1; $m <= 12; $m++) {
                $wave = sin(($m - 4) / 12 * 2 * M_PI);
                foreach (['T2M_MAX_AVG' => 22 + 8 * $wave, 'T2M_MIN_AVG' => 12 + 6 * $wave, 'RH2M' => 65 - ($y % 3), 'WS2M' => 3.0,
                    'ALLSKY_SFC_SW_DWN' => 15 + 9 * sin(($m - 3) / 12 * 2 * M_PI)] as $p => $v) {
                    $rows[] = ['city_id' => $city->id, 'parameter' => $p, 'recorded_at' => sprintf('%d-%02d-01', $y, $m), 'value' => $v];
                }
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            \App\Models\ClimateData::insert($chunk);
        }

        $res = $this->getJson("/api/land-check?city_id={$city->id}&ha=4&irrigated=1")->assertOk();
        $irr = $res->json('report.water.irrigation');
        $this->assertSame('penman_monteith', $irr['method']);
        $w = $irr['crops']['durum_wheat'];
        $this->assertGreaterThan(0, $w['median_mm']);
        $this->assertGreaterThanOrEqual($w['median_mm'], $w['dry_mm']);
        $this->assertEqualsWithDelta($w['median_raw'] * 40, $w['m3_median'], $w['m3_median'] * 0.05); // mm × 10 × 4 ha
        $this->assertNotContains('irrigation', $res->json('report.not_assessed'));
        // Irrigated classes use this FAO-56 need.
        $this->assertSame($w['median_mm'], $res->json('report.crops.durum_wheat.irrigated.irrigation_mm'));

        $this->get("/legacy/land-check?city_id={$city->id}&ha=4&irrigated=1")->assertOk()
            ->assertSee(__('ui.lc_irr_title'))
            ->assertSee(__('ui.lc_irr_volume', ['ha' => '4']))
            ->assertSee(__('ui.lc_irr_caveat'))
            ->assertSee(__('ui.lc_risk_heavy_rain'));
    }
}
