<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\TerrainProfile;
use App\Services\VegetationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Vegetation history (MODIS MOD13Q1 NDVI, ORNL DAAC): vegetation:sync, the season analysis and the report block.
 * The API is faked with the structure of a saved real answer (tests/Fixtures/ornl_mod13q1_meknes_2023.json,
 * 10 dates of 2023 at the Meknès farmland point); values for other dates follow a cereal-like cycle.
 */
class VegetationTest extends TestCase
{
    use FakesNasa, RefreshDatabase;

    private const CFG = 'land_check.vegetation';

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'modis.ornl.gov')) {
                return Http::response($this->ornlAnswer($url));
            }
            if (str_contains($url, 'power.larc.nasa.gov')) {
                return Http::response($this->fixture(str_contains($url, '/monthly/')
                    ? 'power_monthly_agadir_1981_2026.json' : 'power_daily_agadir_1981_1990.json'));
            }
            if (str_contains($url, 'api.opentopodata.org')) {
                return Http::response('Service Unavailable', 503);
            }
        });
    }

    /** The saved real answer, with its subset rebuilt for the requested dates (one fill value on 2019-07-12). */
    private function ornlAnswer(string $url): array
    {
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $json = $this->fixture('ornl_mod13q1_meknes_2023.json');
        $template = $json['subset'][0];
        $json['subset'] = [];
        foreach (VegetationService::composites(self::fromCode($q['startDate']), self::fromCode($q['endDate'])) as $code => $date) {
            $real = collect($this->fixture('ornl_mod13q1_meknes_2023.json')['subset'])->firstWhere('modis_date', $code);
            $json['subset'][] = ['modis_date' => $code, 'calendar_date' => $date, 'data' => [
                $date === '2019-07-12' ? -3000 : ($real['data'][0] ?? self::cereal($date)),
            ]] + $template;
        }

        return $json;
    }

    private static function fromCode(string $code): CarbonImmutable
    {
        return CarbonImmutable::create((int) substr($code, 1, 4), 1, 1)->addDays((int) substr($code, 5) - 1);
    }

    /** A rainfed cereal cycle: bare in summer (0.15), green from December, peak 0.70 in March. Raw MODIS scale. */
    private static function cereal(string $date): int
    {
        $m = (int) substr($date, 5, 2);

        return [1 => 5500, 2 => 6500, 3 => 7000, 4 => 5200, 5 => 2500, 6 => 1600, 7 => 1500, 8 => 1500,
            9 => 1500, 10 => 1600, 11 => 2200, 12 => 3800][$m];
    }

    private function sent(): int
    {
        return count(Http::recorded(fn (Request $r) => str_contains($r->url(), 'modis.ornl.gov')));
    }

    private function city(): City
    {
        $city = City::create(['name' => 'Meknès', 'latitude' => 33.8935, 'longitude' => -5.5473]);
        TerrainProfile::create(['city_id' => $city->id, 'sample_lat' => 33.9435, 'sample_lon' => -5.5473,
            'elevation' => 355, 'slope_pct' => 10.9, 'source' => 'test', 'fetched_at' => now()]);

        return $city;
    }

    public function test_composites_and_the_default_range_of_complete_seasons(): void
    {
        $year = VegetationService::composites(CarbonImmutable::create(2023, 1, 1), CarbonImmutable::create(2023, 12, 31));
        $this->assertCount(23, $year);
        $this->assertSame('2023-01-01', $year['A2023001']);
        $this->assertSame('2023-12-19', $year['A2023353']);

        [$from, $to] = VegetationService::defaultRange(10, CarbonImmutable::create(2026, 11, 14));
        $this->assertSame(['2016-09-01', '2026-08-31'], [$from->toDateString(), $to->toDateString()]);
        [$from] = VegetationService::defaultRange(10, CarbonImmutable::create(2026, 6, 1)); // 2025–26 season not finished
        $this->assertSame('2015-09-01', $from->toDateString());
    }

    public function test_sync_fetches_10_dates_per_request_skips_fill_values_and_resumes(): void
    {
        $city = $this->city();
        [$from, $to] = [CarbonImmutable::create(2018, 9, 1), CarbonImmutable::create(2023, 8, 31)]; // 5 seasons

        $stored = app(VegetationService::class)->sync($city, $from, $to, 0);

        $this->assertSame(12, $this->sent());                                     // 115 composites → 12 requests
        $this->assertSame(114, $stored);                                          // 2019-07-12 is a fill value
        $row = DB::table('ndvi_observations')->where('observed_on', '2023-02-18')->first();
        $this->assertEqualsWithDelta(0.7012, $row->ndvi, 1e-9);                   // real value × 0.0001
        $this->assertEqualsWithDelta(33.9435, (float) $row->sample_lat, 1e-6);    // the slope / soil point
        $q = [];
        parse_str(parse_url(Http::recorded()[0][0]->url(), PHP_URL_QUERY), $q);
        $this->assertSame(['250m_16_days_NDVI', 'A2018257', '0'], [$q['band'], $q['startDate'], $q['kmAboveBelow']]);

        // Run again: only the date that came back as a fill value is asked again (1 request).
        app(VegetationService::class)->sync($city, $from, $to, 0);
        $this->assertSame(13, $this->sent());
    }

    public function test_command_reports_progress_and_the_estimate(): void
    {
        $this->city();
        $this->artisan('vegetation:sync', ['--city' => 'Meknès', '--seasons' => 1, '--pause' => 0])
            ->expectsOutputToContain('up to 3 requests per location')
            ->expectsOutputToContain('request 3 / 3')
            ->expectsOutputToContain('23 NDVI values stored')
            ->assertSuccessful();
    }

    public function test_season_analysis_patterns(): void
    {
        $cfg = config(self::CFG);
        $series = fn (callable $f) => collect(VegetationService::composites(CarbonImmutable::create(2015, 9, 1), CarbonImmutable::create(2020, 8, 31)))
            ->mapWithKeys(fn ($d) => [$d => $f($d)])->all();

        $crop = VegetationService::analyze($series(fn ($d) => self::cereal($d) / 10000), $cfg);
        $this->assertSame('most', $crop['pattern']);
        $this->assertSame([5, 5, 100], [$crop['n_years'], $crop['clear_years'], $crop['share_clear_pct']]);
        $this->assertSame([2016, 2020], [$crop['from'], $crop['to']]);
        $this->assertSame(0.7, $crop['years'][2018]['peak']);
        $this->assertSame('03', substr($crop['years'][2018]['peak_date'], 5, 2));
        $this->assertCount(23, $crop['curve']);
        $this->assertSame(0.15, $crop['curve'][0]);                               // September, bare soil

        $this->assertSame('evergreen', VegetationService::analyze($series(fn () => 0.62), $cfg)['pattern']);
        $this->assertSame('rare', VegetationService::analyze($series(fn () => 0.12), $cfg)['pattern']);
        // No green-up in the 2016–17 and 2017–18 seasons (Sep 2016 → Aug 2018): 3 of 5 seasons clear (60 %) → "some".
        $some = VegetationService::analyze($series(fn ($d) => ($d >= '2016-09-01' && $d <= '2018-08-31') ? 0.14 : self::cereal($d) / 10000), $cfg);
        $this->assertSame('some', $some['pattern']);
        $this->assertSame(3, $some['clear_years']);

        $this->assertNull(VegetationService::analyze(['2020-01-01' => 0.5], $cfg)); // too few composites
    }

    public function test_report_shows_the_ndvi_curve_from_the_database_only(): void
    {
        $city = $this->city();

        foreach (['fr', 'ar', 'ary'] as $loc) {
            $this->withSession(['locale' => $loc])->get("/legacy/land-check?city_id={$city->id}&ha=3")->assertOk()
                ->assertSee(__('ui.lc_veg_title', [], $loc))
                ->assertSee(__('ui.lc_veg_missing', [], $loc));
        }
        $this->assertSame(0, $this->sent()); // never fetched during a web request

        app(VegetationService::class)->sync($city, CarbonImmutable::create(2018, 9, 1), CarbonImmutable::create(2023, 8, 31), 0);
        $sentAfterSync = $this->sent();

        $res = $this->getJson("/api/land-check?city_id={$city->id}&ha=3")->assertOk();
        $res->assertJsonPath('report.vegetation.pattern', 'most')
            ->assertJsonPath('report.vegetation.n_years', 5);
        $this->assertNotContains('vegetation', $res->json('report.not_assessed')); // optional: never "missing"

        foreach (['fr', 'ar', 'ary'] as $loc) {
            $this->withSession(['locale' => $loc])->get("/legacy/land-check?city_id={$city->id}&ha=3")->assertOk()
                ->assertSee('class="ndvi-median"', false)
                ->assertSee(__('ui.lc_veg_hint', [], $loc));
        }
        $this->assertSame($sentAfterSync, $this->sent());
    }
}
