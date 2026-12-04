<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\SoilProfile;
use App\Services\FieldLocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Step 1 of the planner: POST /api/field (a pin on the farmer's field) and GET /api/location (a preset city). */
class FieldApiTest extends TestCase
{
    use FakesNasa, FakesSoilGrids, RefreshDatabase;

    private bool $nasaDown = false;
    private bool $soilDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

        // One switchable fake for both services, built from saved real responses.
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'power.larc.nasa.gov')) {
                if ($this->nasaDown) {
                    return Http::response('Service Unavailable', 503);
                }

                return Http::response($this->fixture(str_contains($url, '/monthly/')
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

    public function test_snapping_to_the_power_grid(): void
    {
        $this->assertSame([31.5, -8.125], FieldLocator::snap(31.62, -8.10));
        $this->assertSame([31.5, -8.125], FieldLocator::snap(31.74, -7.82));   // same cell
        $this->assertSame([32.0, -8.125], FieldLocator::snap(31.76, -8.10));   // next cell north
        $this->assertSame([33.5, -7.5], FieldLocator::snap(33.5731, -7.5898)); // Casablanca
    }

    public function test_a_field_pin_creates_one_row_per_grid_cell_and_fetches_its_data_once(): void
    {
        $res = $this->postJson('/api/field', ['lat' => 31.62, 'lon' => -8.10])->assertOk();

        $res->assertJsonPath('city.lat', 31.5)
            ->assertJsonPath('city.lon', -8.125)
            ->assertJsonPath('city.is_preset', false)
            ->assertJsonPath('city.name', 'Parcelle (31,50 ; −8,13)')
            ->assertJsonPath('soil.texture', 'sandy_clay_loam')
            ->assertJsonPath('soil.source', 'SoilGrids 250 m')
            ->assertJsonPath('fallback', null);

        $city = City::where('is_preset', false)->sole();
        $this->assertSame('Point 31.50, -8.13', $city->name);
        // Soil is sampled at the clicked point, not at the grid centre.
        $this->assertSame([31.62, -8.1], [SoilProfile::first()->sample_lat, SoilProfile::first()->sample_lon]);
        $this->assertSame(2, $this->sent('power.larc.nasa.gov'));   // monthly + daily
        $this->assertSame(1, $this->sent('rest.isric.org'));

        // Another pin in the same cell reuses the row and the stored data.
        $this->postJson('/api/field', ['lat' => 31.74, 'lon' => -7.82])->assertOk()->assertJsonPath('city.id', $city->id);
        $this->assertSame(1, City::where('is_preset', false)->count());
        $this->assertSame(2, $this->sent('power.larc.nasa.gov'));
        $this->assertSame(1, $this->sent('rest.isric.org'));

        // In Darija the name uses Arabic words and a decimal point.
        $this->withSession(['locale' => 'ary'])->postJson('/api/field', ['lat' => 31.62, 'lon' => -8.10])
            ->assertJsonPath('city.name', 'البلاصة (31.50، −8.13)');
    }

    public function test_points_outside_morocco_are_rejected_with_a_translated_message(): void
    {
        $this->postJson('/api/field', ['lat' => 40.4, 'lon' => -3.7]) // Madrid
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lat' => __('ui.err_bounds', [], 'fr')]);

        $this->withSession(['locale' => 'ar'])->postJson('/api/field', ['lat' => 31.6, 'lon' => 5.0]) // Algeria, east of the box
            ->assertStatus(422)
            ->assertJsonValidationErrors(['lat' => __('ui.err_bounds', [], 'ar')]);

        $this->postJson('/api/field', ['lat' => 'abc'])->assertStatus(422)->assertJsonValidationErrors(['lat', 'lon']);

        $this->assertSame(0, City::count());
        Http::assertNothingSent();
    }

    public function test_nasa_down_falls_back_to_the_nearest_preset_city_with_a_notice(): void
    {
        $marrakech = City::create(['name' => 'Marrakech', 'name_ar' => 'مراكش', 'latitude' => 31.6295, 'longitude' => -7.9811]);
        City::create(['name' => 'Agadir', 'latitude' => 30.4278, 'longitude' => -9.5981]);
        Artisan::call('climate:sync', ['--city' => 'Marrakech']);   // the preset has stored data

        $this->nasaDown = true;
        $this->postJson('/api/field', ['lat' => 31.9, 'lon' => -8.4])
            ->assertOk()
            ->assertJsonPath('city.id', $marrakech->id)
            ->assertJsonPath('fallback.notice', __('ui.field_fallback', ['city' => 'Marrakech'], 'fr'));

        $this->assertSame(0, City::where('is_preset', false)->count()); // no empty row left behind
    }

    public function test_nasa_down_with_no_usable_preset_returns_a_translated_502(): void
    {
        $this->nasaDown = true;
        City::create(['name' => 'Marrakech', 'latitude' => 31.6295, 'longitude' => -7.9811]); // no data stored

        $this->withSession(['locale' => 'ary'])->postJson('/api/field', ['lat' => 31.9, 'lon' => -8.4])
            ->assertStatus(502)
            ->assertExactJson(['message' => __('ui.err_api', [], 'ary')]);
    }

    public function test_soilgrids_down_still_returns_the_field_without_soil(): void
    {
        $this->soilDown = true;

        $this->postJson('/api/field', ['lat' => 31.62, 'lon' => -8.10])
            ->assertOk()
            ->assertJsonPath('soil', null)
            ->assertJsonPath('city.is_preset', false);

        $this->assertSame(1, $this->sent('rest.isric.org')); // a single attempt during the request
    }

    public function test_field_creation_is_throttled_to_10_per_minute(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/field', ['lat' => 40, 'lon' => 0])->assertStatus(422);
        }
        $this->postJson('/api/field', ['lat' => 40, 'lon' => 0])->assertStatus(429);
    }

    public function test_preset_location_returns_its_stored_soil_without_calling_soilgrids(): void
    {
        $city = City::create(['name' => 'Marrakech', 'name_ar' => 'مراكش', 'latitude' => 31.6295, 'longitude' => -7.9811]);
        Artisan::call('climate:sync', ['--city' => 'Marrakech']);
        $this->assertSame(0, $this->sent('rest.isric.org'));

        $this->withSession(['locale' => 'ar'])->getJson("/api/location?city_id={$city->id}")
            ->assertOk()
            ->assertJsonPath('city.name', 'مراكش')
            ->assertJsonPath('city.is_preset', true)
            ->assertJsonPath('soil', null); // soil:sync not run: the farmer chooses the texture
        $this->assertSame(0, $this->sent('rest.isric.org'));
    }

    public function test_the_trend_map_lists_preset_cities_only(): void
    {
        $this->postJson('/api/field', ['lat' => 31.62, 'lon' => -8.10])->assertOk();
        City::create(['name' => 'Marrakech', 'latitude' => 31.6295, 'longitude' => -7.9811]);

        $this->getJson('/api/trends/map')->assertOk()->assertJsonCount(1, 'cities')->assertJsonPath('cities.0.name', 'Marrakech');
    }
}
