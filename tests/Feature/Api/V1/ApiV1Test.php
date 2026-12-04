<?php

namespace Tests\Feature\Api\V1;

use App\Models\City;
use App\Models\ClimateIndicator;
use App\Models\SoilProfile;
use App\Services\NasaPowerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\FakesNasa;
use Tests\TestCase;

/**
 * Contract of the stateless /api/v1 (React frontend): same results as the legacy session-based /api/*,
 * language per request, no CSRF, CORS limited to the configured origins, rate limits kept.
 */
class ApiV1Test extends TestCase
{
    use FakesNasa, RefreshDatabase;

    private const ORIGIN = 'http://localhost:8080';

    /** Agadir with its saved monthly NASA record and 45 seasons of season indicators (as in PlanApiTest). */
    private function cityWithSeasons(): City
    {
        $this->fakeNasaUp();
        $city = $this->agadir();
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

        return $city;
    }

    private function planQuery(City $city): string
    {
        return http_build_query([
            'city_id' => $city->id, 'texture' => 'loam', 'ph' => 7.8, 'om' => 'low', 'soil_source' => 'soilgrids',
            'last' => 'durum_wheat', 'before' => 'soft_wheat', 'irrigated' => 0, 'w_soil' => 50, 'w_water' => 70, 'w_stability' => 50,
        ]);
    }

    // ------------------------------------------------------------------ parity with the legacy API

    public function test_plan_is_identical_to_the_legacy_endpoint_in_every_language(): void
    {
        $city = $this->cityWithSeasons();
        $q = $this->planQuery($city);

        foreach (['fr', 'ar', 'ary'] as $lang) {
            $legacy = $this->withSession(['locale' => $lang])->getJson("/api/plan?$q")->assertOk()->json();
            $v1 = $this->getJson("/api/v1/plan?$q&lang=$lang")->assertOk()->assertHeader('Content-Language', $lang)->json();

            $this->assertSame($legacy, $v1, "plan differs for $lang");
            $this->assertCount(3, $v1['rotations']);
        }
    }

    public function test_trend_and_map_are_identical_to_the_legacy_endpoints(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();

        $legacy = $this->getJson("/api/trend?city_id={$city->id}")->assertOk()->json();
        $this->assertSame($legacy, $this->getJson("/api/v1/trend?city_id={$city->id}")->assertOk()->json());

        $legacyMap = $this->getJson('/api/trends/map')->assertOk()->json();
        $this->assertSame($legacyMap, $this->getJson('/api/v1/trends/map')->assertOk()->json());
    }

    public function test_location_matches_the_legacy_endpoint(): void
    {
        $city = $this->cityWithSeasons();
        Http::fake(); // no further download: data is stored

        $this->assertSame(
            $this->getJson("/api/location?city_id={$city->id}")->assertOk()->json(),
            $this->getJson("/api/v1/location?city_id={$city->id}")->assertOk()->json(),
        );
    }

    // ------------------------------------------------------------------ language

    public function test_language_comes_from_the_query_then_accept_language_without_a_session(): void
    {
        $this->getJson('/api/v1/meta')->assertOk()->assertJsonPath('locale', 'fr')->assertHeader('Content-Language', 'fr');
        $this->getJson('/api/v1/meta?lang=ar')->assertOk()->assertJsonPath('locale', 'ar');
        $this->getJson('/api/v1/meta?lang=ary')->assertOk()->assertJsonPath('locale', 'ary');
        $this->getJson('/api/v1/meta', ['Accept-Language' => 'ar-MA,ar;q=0.9,fr;q=0.8'])->assertOk()->assertJsonPath('locale', 'ar');

        // ?lang wins over Accept-Language; an unknown language falls back to French.
        $this->getJson('/api/v1/meta?lang=fr', ['Accept-Language' => 'ar'])->assertJsonPath('locale', 'fr');
        $this->getJson('/api/v1/meta?lang=xx')->assertJsonPath('locale', 'fr');

        // The session set by the Blade language switch does not leak into /api/v1.
        $this->withSession(['locale' => 'ar'])->getJson('/api/v1/meta')->assertJsonPath('locale', 'fr');
    }

    public function test_amazigh_is_served_in_french_with_an_explicit_fallback_header(): void
    {
        $this->getJson('/api/v1/meta?lang=zgh')->assertOk()
            ->assertJsonPath('locale', 'fr')
            ->assertHeader('Content-Language', 'fr')
            ->assertHeader('X-Locale-Fallback', 'zgh->fr');

        $this->getJson('/api/v1/meta?lang=ar')->assertHeaderMissing('X-Locale-Fallback');
    }

    // ------------------------------------------------------------------ new endpoints

    public function test_meta_exposes_the_form_constants_and_translated_labels(): void
    {
        $res = $this->getJson('/api/v1/meta?lang=ar')->assertOk()
            ->assertJsonCount(12, 'textures')
            ->assertJsonCount(14, 'crops')
            ->assertJsonCount(3, 'organic_matter.classes')
            ->assertJsonCount(3, 'seasons')
            ->assertJsonPath('weights.default', 50)
            ->assertJsonPath('bounds.lat_min', 20.7)
            ->assertJsonPath('grid.lon_step', 0.625)
            ->assertJsonPath('baseline.from', 1991)
            ->assertJsonPath('locale_fallbacks.zgh', 'fr');

        $this->assertSame(__('ui.crit_soil', [], 'ar'), $res->json('labels.crit_soil'));
        foreach (['scn_dry', 'confidence', 'why_not_title', 'rejected_title', 'shift_title', 'plan_btn', 'step1_title', 'badge_strong', 'map_title'] as $key) {
            $this->assertNotEmpty($res->json("labels.$key"), "label $key missing from /meta");
        }
        $this->assertSame(__('ui.tex_loam', [], 'ar'), $res->json('textures.3.label'));
        $this->assertSame('loam', $res->json('textures.3.key'));
        $this->assertSame('fam-cereal', $res->json('crops.durum_wheat.color'));
        $this->assertArrayNotHasKey('hero_title', $res->json('labels')); // Blade-only texts are not exposed
    }

    public function test_meta_serves_every_land_check_label_and_the_sources_table(): void
    {
        foreach (['fr', 'ar', 'ary'] as $lang) {
            $labels = $this->getJson("/api/v1/meta?lang=$lang")->assertOk()->json('labels');
            // Parity with the Blade report: every lc_* / texgrp_* key of lang/{lang}/ui.php, with the same text.
            $expected = array_filter(trans('ui', [], $lang), fn ($k) => str_starts_with($k, 'lc_') || str_starts_with($k, 'texgrp_'), ARRAY_FILTER_USE_KEY);
            $this->assertCount(count($expected), array_intersect_key($labels, $expected), "missing land check labels for $lang");
            foreach ($expected as $key => $text) {
                $this->assertSame($text, $labels[$key], "$lang.$key differs from the Blade wording");
            }
        }

        $this->getJson('/api/v1/meta')
            ->assertJsonCount(count(config('land_check.datasets')), 'land_check.datasets')
            ->assertJsonPath('land_check.datasets.0.key', 'srtm')
            ->assertJsonPath('land_check.datasets.0.license', 'public')
            ->assertJsonPath('land_check.framework_url', config('land_check.framework.url'));
    }

    public function test_cities_lists_presets_only_with_stored_data_flags(): void
    {
        $agadir = $this->cityWithSeasons();
        $agadir->update(['name_ar' => 'أكادير']);
        $rabat = City::create(['name' => 'Rabat', 'name_ar' => 'الرباط', 'region' => 'Rabat-Salé-Kénitra', 'latitude' => 34.0209, 'longitude' => -6.8416]);
        SoilProfile::create(['city_id' => $rabat->id, 'texture_class' => 'clay', 'source' => 'SoilGrids 250 m']);
        City::create(['name' => 'Point', 'latitude' => 31.5, 'longitude' => -8.125, 'is_preset' => false]);

        $this->getJson('/api/v1/cities')->assertOk()
            ->assertJsonCount(2, 'cities')
            ->assertJsonPath('cities.0.name', 'Agadir')
            ->assertJsonPath('cities.0.has_climate', true)
            ->assertJsonPath('cities.0.has_soil', false)
            ->assertJsonPath('cities.1.name', 'Rabat')
            ->assertJsonPath('cities.1.has_climate', false)
            ->assertJsonPath('cities.1.has_soil', true)
            ->assertJsonPath('cities.1.region', 'Rabat-Salé-Kénitra');

        $this->getJson('/api/v1/cities?lang=ar')->assertJsonPath('cities.0.name', 'أكادير')->assertJsonPath('cities.0.name_fr', 'Agadir');
    }

    // ------------------------------------------------------------------ validation, CSRF, CORS, throttling

    public function test_validation_errors_are_kept_and_localized(): void
    {
        $this->getJson('/api/v1/plan')->assertStatus(422)->assertJsonValidationErrors(['city_id']);
        $this->getJson('/api/v1/plan?city_id=999')->assertStatus(422)->assertJsonValidationErrors(['city_id']);
        $this->getJson('/api/v1/trend')->assertStatus(422)->assertJsonValidationErrors(['city_id']);
        $this->getJson('/api/v1/land-check')->assertStatus(422)->assertJsonValidationErrors(['city_id', 'lat', 'ha']);

        $this->postJson('/api/v1/field?lang=ar', ['lat' => 40.4, 'lon' => -3.7]) // Madrid: outside Morocco
            ->assertStatus(422)->assertJsonPath('message', __('ui.err_bounds', [], 'ar'));
    }

    public function test_v1_routes_are_stateless_api_routes_without_session_or_csrf(): void
    {
        // Laravel skips CSRF verification while running tests, so check the middleware stack itself:
        // /api/v1 uses the "api" group (no session, no CSRF), the legacy /api/field keeps the "web" group.
        $v1 = app('router')->getRoutes()->getByName('v1.field');
        $legacy = app('router')->getRoutes()->getByName('api.field');

        $this->assertContains('api', $v1->gatherMiddleware());
        $this->assertNotContains('web', $v1->gatherMiddleware());
        $this->assertContains('web', $legacy->gatherMiddleware());

        $res = $this->postJson('/api/v1/field', ['lat' => 40.4, 'lon' => -3.7])->assertStatus(422);
        $this->assertSame([], $res->headers->getCookies(), 'a stateless route must not set cookies');
        $this->assertNotEmpty($this->get('/legacy/planner')->headers->getCookies(), 'the web routes still use the session');
    }

    public function test_cors_allows_only_configured_origins(): void
    {
        $this->getJson('/api/v1/meta', ['Origin' => self::ORIGIN])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::ORIGIN);

        $res = $this->getJson('/api/v1/meta', ['Origin' => 'https://evil.example']);
        $res->assertOk();
        $this->assertNull($res->headers->get('Access-Control-Allow-Origin'));

        $this->call('OPTIONS', '/api/v1/field', [], [], [], [
            'HTTP_ORIGIN' => self::ORIGIN,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
        ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', self::ORIGIN);
    }

    public function test_rate_limits_are_kept(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/field', ['lat' => 40.4, 'lon' => -3.7])->assertStatus(422);
        }
        $this->postJson('/api/v1/field', ['lat' => 40.4, 'lon' => -3.7])->assertStatus(429);

        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/land-check?lat=40.4&lon=-3.7&ha=1')->assertStatus(422);
        }
        $this->getJson('/api/v1/land-check?lat=40.4&lon=-3.7&ha=1')->assertStatus(429);
        // A stored city_id is a cheap read and keeps the 120/min budget.
        $this->getJson('/api/v1/land-check?city_id=999&ha=1')->assertStatus(422);
    }

    public function test_page_reads_do_not_use_up_the_field_creation_budget(): void
    {
        // A farmer opens the planner (meta, cities, location, plan…) and only then pins a field.
        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/v1/meta')->assertOk();
        }
        $this->postJson('/api/v1/field', ['lat' => 40.4, 'lon' => -3.7])->assertStatus(422); // not 429
    }

    public function test_legacy_routes_are_unchanged(): void
    {
        $this->getJson('/api/plan')->assertStatus(422);
        $this->get('/legacy')->assertOk();
        $this->get('/legacy/planner')->assertOk();
        $this->get('/legacy/climate-detective')->assertOk();
        $this->get('/legacy/map')->assertOk();
        $this->get('/legacy/land-check')->assertOk();
    }
}
