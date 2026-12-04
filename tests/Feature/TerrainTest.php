<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\ClimateIndicator;
use App\Models\SoilProfile;
use App\Models\TerrainProfile;
use App\Services\NasaPowerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Terrain (NASA SRTM 30 m via Open Topo Data): terrain:sync and the land check relief / erosion sections.
 * Open Topo Data is faked with a saved real answer (tests/Fixtures/opentopodata_meknes_3x3.json, 2026-11-14).
 */
class TerrainTest extends TestCase
{
    use FakesNasa, RefreshDatabase;

    private bool $topoDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'api.opentopodata.org')) {
                return $this->topoDown
                    ? Http::response(['status' => 'INVALID_REQUEST', 'error' => 'Too many requests'], 429)
                    : Http::response($this->fixture('opentopodata_meknes_3x3.json'));
            }
            if (str_contains($url, 'power.larc.nasa.gov')) {
                return Http::response($this->fixture(str_contains($url, '/monthly/')
                    ? 'power_monthly_agadir_1981_2026.json' : 'power_daily_agadir_1981_1990.json'));
            }
        });
    }

    private function sent(): int
    {
        return count(Http::recorded(fn (Request $r) => str_contains($r->url(), 'api.opentopodata.org')));
    }

    /** A preset city with monthly NASA data, 45 seasons and a SoilGrids profile sampled 5 km away. */
    private function city(string $name = 'Meknès'): City
    {
        $city = City::create(['name' => $name, 'latitude' => 33.8935, 'longitude' => -5.5473]);
        app(NasaPowerService::class)->sync($city);
        $rows = [];
        foreach (range(1982, 2026) as $i => $y) {
            foreach (['season_rain' => 400 + ($i % 4) * 60, 'spring_heat_days' => 8, 'frost_days' => 0, 'season_dry_spell' => 25] as $n => $v) {
                $rows[] = ['city_id' => $city->id, 'year' => $y, 'indicator' => $n, 'value' => $v, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        ClimateIndicator::insert($rows);
        SoilProfile::create(['city_id' => $city->id, 'clay' => 38, 'sand' => 19, 'silt' => 43, 'soc' => 15.9, 'ph' => 8.0,
            'nitrogen' => 1.27, 'texture_class' => 'silty_clay_loam', 'sample_lat' => 33.9435, 'sample_lon' => -5.5473,
            'source' => 'SoilGrids 250 m', 'fetched_at' => now()]);

        return $city;
    }

    public function test_terrain_sync_measures_the_slope_at_the_soil_sample_point(): void
    {
        $city = $this->city();

        $this->artisan('terrain:sync')->expectsOutputToContain('slope 10.9 %')->assertSuccessful();

        $t = TerrainProfile::where('city_id', $city->id)->first();
        $this->assertSame(10.9, $t->slope_pct);
        $this->assertSame(355.0, $t->elevation);
        $this->assertSame([33.9435, -5.5473], [$t->sample_lat, $t->sample_lon]); // the farmland of the soil profile
        $this->assertSame(1, $this->sent());

        // One request with the 9 grid points.
        $url = urldecode(Http::recorded(fn (Request $r) => str_contains($r->url(), 'opentopodata'))->first()[0]->url());
        $this->assertSame(8, substr_count($url, '|'));

        // Stored → skipped without --force; with --force it calls again.
        $this->artisan('terrain:sync')->expectsOutputToContain('already stored')->assertSuccessful();
        $this->assertSame(1, $this->sent());
        $this->artisan('terrain:sync', ['--force' => true])->assertSuccessful();
        $this->assertSame(2, $this->sent());
    }

    public function test_terrain_sync_fails_gracefully_when_open_topo_data_refuses(): void
    {
        $this->city();
        $this->topoDown = true;

        $this->artisan('terrain:sync')->expectsOutputToContain('failed')->assertFailed();
        $this->assertSame(0, TerrainProfile::count());
    }

    public function test_land_check_shows_relief_slope_class_and_erosion_potential(): void
    {
        $city = $this->city();

        $res = $this->getJson("/api/land-check?city_id={$city->id}&ha=5")->assertOk();

        $res->assertJsonPath('report.terrain.slope_pct', 10.9)
            ->assertJsonPath('report.terrain.class', 'S3')                         // 10–20 %
            ->assertJsonPath('report.crops.durum_wheat.rainfed.factors.slope', 'S3');
        $this->assertNotContains('terrain', $res->json('report.not_assessed'));
        $this->assertNotNull($res->json('report.soil.k_factor'));
        $this->assertContains($res->json('report.erosion.level'), ['low', 'moderate', 'high']);
        $this->assertSame(1, $this->sent()); // fetched once on demand, then stored

        $this->getJson("/api/land-check?city_id={$city->id}&ha=5")->assertOk();
        $this->assertSame(1, $this->sent()); // database first

        $this->get("/legacy/land-check?city_id={$city->id}&ha=5")->assertOk()
            ->assertSee(__('ui.lc_relief'))
            ->assertSee(__('ui.lc_slope_S3'))
            ->assertSee(__('ui.lc_kfactor'));
    }

    public function test_open_topo_data_down_leaves_relief_and_erosion_not_assessed(): void
    {
        $city = $this->city();
        $this->topoDown = true;

        foreach (['fr', 'ar', 'ary'] as $loc) {
            $this->withSession(['locale' => $loc])->get("/legacy/land-check?city_id={$city->id}&ha=5")->assertOk()
                ->assertSee(__('ui.lc_relief_missing', [], $loc))
                ->assertSee(__('ui.lc_risk_erosion_method_na', [], $loc));
        }

        $res = $this->getJson("/api/land-check?city_id={$city->id}&ha=5")->assertOk();
        $res->assertJsonPath('report.terrain', null)->assertJsonPath('report.erosion', null);
        $this->assertContains('terrain', $res->json('report.not_assessed'));
        $this->assertSame(4, $this->sent()); // one short attempt per request, no retries
    }
}
