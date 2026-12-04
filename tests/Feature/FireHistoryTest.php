<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\SoilProfile;
use App\Services\FireHistoryService;
use App\Services\LandCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * NASA FIRMS fire history: fires:import, the radius query and the land check section.
 * Fixtures (tests/Fixtures, archive CSV format): firms_viirs_sample.csv (11 rows) and firms_modis_sample.csv (2 rows),
 * points chosen around 33.9435 N, 5.5473 W (0.76, 0.78, 1.18, 3.88, 6.29, 8.57 and 28.85 km away).
 */
class FireHistoryTest extends TestCase
{
    use FakesNasa, RefreshDatabase;

    private const LAT = 33.9435;
    private const LON = -5.5473;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'power.larc.nasa.gov')) {
                return Http::response($this->fixture(str_contains($request->url(), '/monthly/')
                    ? 'power_monthly_agadir_1981_2026.json' : 'power_daily_agadir_1981_1990.json'));
            }
            if (str_contains($request->url(), 'api.opentopodata.org')) {
                return Http::response('Service Unavailable', 503);
            }
        });
    }

    private function import(): void
    {
        $this->artisan('fires:import', ['path' => base_path('tests/Fixtures')])->assertSuccessful();
    }

    public function test_import_keeps_vegetation_fires_inside_morocco_and_is_idempotent(): void
    {
        $this->artisan('fires:import', ['path' => base_path('tests/Fixtures')])
            ->expectsOutputToContain('9 detections kept of 13 rows (2 files)')
            ->assertSuccessful();

        $this->assertSame(9, DB::table('fire_detections')->count());
        $this->assertSame(0, DB::table('fire_detections')->where('type', 2)->count());        // static land source skipped
        $this->assertSame(0, DB::table('fire_detections')->where('confidence', 'l')->count()); // VIIRS low confidence skipped
        $this->assertSame(0, DB::table('fire_detections')->where('latitude', '>', 36)->count()); // outside Morocco skipped
        $this->assertSame(1, DB::table('fire_detections')->where('instrument', 'MODIS')->count()); // MODIS confidence 20 skipped

        $this->import(); // same files again: nothing added
        $this->assertSame(9, DB::table('fire_detections')->count());
    }

    public function test_import_explains_missing_or_wrong_files(): void
    {
        $this->artisan('fires:import', ['path' => base_path('tests/Fixtures/nothing-here')])
            ->expectsOutputToContain('No FIRMS CSV file found')->assertFailed();

        $this->artisan('fires:import', ['path' => base_path('tests/Fixtures/soilgrids_marrakech_north_5km.json')])
            ->expectsOutputToContain('not a FIRMS CSV')->assertFailed();
    }

    public function test_radius_query_counts_detections_per_covered_year(): void
    {
        $this->assertNull(app(FireHistoryService::class)->around(self::LAT, self::LON)); // nothing imported
        $this->import();

        $a = app(FireHistoryService::class)->around(self::LAT, self::LON);

        $this->assertSame(['MODIS', 'VIIRS'], $a['instruments']);
        $this->assertSame([2005, 2023], [$a['from'], $a['to']]);
        // MODIS covers 2005 only and VIIRS 2012–2023: the 2006–2011 gap is not counted as zero.
        $this->assertSame(array_merge([2005], range(2012, 2023)), array_keys($a['years']));
        $this->assertSame([2 => 0, 10 => 1], $a['years'][2005]); // MODIS 3.88 km
        $this->assertSame([2 => 1, 10 => 1], $a['years'][2014]); // 0.76 km
        $this->assertSame([2 => 0, 10 => 1], $a['years'][2016]); // 6.29 km
        $this->assertSame([2 => 2, 10 => 3], $a['years'][2020]); // 0.78, 1.18 and 8.57 km
        $this->assertSame([2 => 0, 10 => 0], $a['years'][2021]); // 28.85 km: outside both radii
    }

    public function test_fire_section_levels(): void
    {
        $svc = new LandCheckService(config('land_check'), config('crops'));
        $years = fn (int $withFire, int $n) => ['years' => array_map(fn ($i) => [2 => $i < $withFire ? 1 : 0, 10 => $i < $withFire ? 2 : 0], range(0, $n - 1)),
            'from' => 2012, 'to' => 2012 + $n - 1, 'instruments' => ['VIIRS']];

        $this->assertSame('low', $svc->fireSection($years(0, 12))['level']);
        $this->assertSame('moderate', $svc->fireSection($years(3, 12))['level']); // 25 %
        $s = $svc->fireSection($years(6, 12));
        $this->assertSame('high', $s['level']);                                     // 50 %
        $this->assertSame([6, 12, 12], [$s['total_near'], $s['total_far'], $s['years_covered']]);
        $this->assertNull($svc->fireSection(null));
    }

    public function test_land_check_fire_section_in_all_three_locales(): void
    {
        $city = City::create(['name' => 'Meknès', 'latitude' => 33.8935, 'longitude' => -5.5473]);
        SoilProfile::create(['city_id' => $city->id, 'clay' => 38, 'sand' => 19, 'silt' => 43, 'soc' => 15.9, 'ph' => 8.0,
            'nitrogen' => 1.27, 'texture_class' => 'silty_clay_loam', 'sample_lat' => self::LAT, 'sample_lon' => self::LON,
            'source' => 'SoilGrids 250 m', 'fetched_at' => now()]);

        // Nothing imported yet: "not assessed".
        $res = $this->getJson("/api/land-check?city_id={$city->id}&ha=2")->assertOk();
        $res->assertJsonPath('report.fire', null);
        $this->assertContains('fire', $res->json('report.not_assessed'));
        $this->get("/legacy/land-check?city_id={$city->id}&ha=2")->assertOk()->assertSee(__('ui.lc_risk_fire_method_na'));

        $this->import();

        // Counted around the soil sample point (the farmland), not the city centre 5.6 km south.
        $res = $this->getJson("/api/land-check?city_id={$city->id}&ha=2")->assertOk();
        $res->assertJsonPath('report.fire.total_near', 3)
            ->assertJsonPath('report.fire.total_far', 6)
            ->assertJsonPath('report.fire.years_near', 2)
            ->assertJsonPath('report.fire.years_covered', 13)
            ->assertJsonPath('report.fire.level', 'moderate');  // 2 of 13 years = 15 %
        $this->assertNotContains('fire', $res->json('report.not_assessed'));

        foreach (['fr', 'ar', 'ary'] as $loc) {
            $this->withSession(['locale' => $loc])->get("/legacy/land-check?city_id={$city->id}&ha=2")->assertOk()
                ->assertSee(__('ui.lc_fire_label', [], $loc))
                ->assertSee(__('ui.lc_risk_fire', [], $loc))
                ->assertSee('2020: 3', false);
        }
    }
}
