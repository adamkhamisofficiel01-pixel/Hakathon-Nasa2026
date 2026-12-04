<?php

namespace Tests\Feature\Api\V1;

use App\Models\City;
use App\Models\ClimateIndicator;
use App\Models\SoilProfile;
use App\Models\TerrainProfile;
use App\Services\SiteScreeningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * GET /api/v1/site-screening: real-estate preliminary screening. Composition of existing data only:
 * no construction score, no "safe", flood hazard and the other uncovered topics always "not assessed".
 */
class SiteScreeningTest extends TestCase
{
    use RefreshDatabase;

    private function site(bool $withSoil = true, int $heavyDays = 4): City
    {
        Http::preventStrayRequests();
        $city = City::create(['name' => 'Testville', 'region' => 'Marrakech-Safi', 'latitude' => 31.6, 'longitude' => -8.0]);
        TerrainProfile::create([
            'city_id' => $city->id, 'sample_lat' => 31.6, 'sample_lon' => -8.0, 'elevation' => 470.0, 'slope_pct' => 6.5,
            'source' => 'NASA SRTM 30 m (Open Topo Data)', 'fetched_at' => now(),
        ]);
        if ($withSoil) {
            SoilProfile::create([
                'city_id' => $city->id, 'clay' => 48.0, 'sand' => 22.0, 'silt' => 30.0, 'soc' => 9.0, 'ph' => 8.1,
                'nitrogen' => 0.9, 'texture_class' => 'clay', 'sample_lat' => 31.65, 'sample_lon' => -8.0,
                'source' => 'SoilGrids 250 m', 'fetched_at' => now(),
            ]);
        }
        $rows = [];
        foreach (range(2001, 2025) as $y) {
            $rows[] = ['city_id' => $city->id, 'year' => $y, 'indicator' => 'heavy_rain_days', 'value' => $heavyDays, 'created_at' => now(), 'updated_at' => now()];
        }
        ClimateIndicator::insert($rows);

        return $city;
    }

    public function test_reports_observations_concerns_and_not_assessed_topics_with_provenance(): void
    {
        $city = $this->site();

        $res = $this->getJson("/api/v1/site-screening?city_id={$city->id}&ha=2.5")->assertOk()
            ->assertJsonPath('location.region', 'Marrakech-Safi')
            ->assertJsonPath('query.ha', 2.5)
            ->assertJsonPath('terrain.slope_pct', 6.5)
            ->assertJsonPath('soil.texture_group', 'heavy')
            ->assertJsonPath('heavy_rain.level', 'high') // 4 days/year > 3 (existing land check level)
            ->assertJsonPath('provenance.soil.nature', 'modeled')
            ->assertJsonPath('provenance.terrain.nature', 'measured');

        $concerns = array_column($res->json('concerns'), 'code');
        $this->assertContains('heavy_rain', $concerns);
        $this->assertContains('clay_soil', $concerns);

        $notAssessed = array_column($res->json('not_assessed'), 'reason', 'code');
        foreach (SiteScreeningService::ALWAYS_NOT_ASSESSED as $topic) {
            $this->assertSame('no_dataset', $notAssessed[$topic] ?? null, "$topic must stay not assessed");
        }
        $this->assertSame('missing_data', $notAssessed['fire']);       // no FIRMS file imported
        $this->assertSame('missing_data', $notAssessed['vegetation']); // no NDVI synced
    }

    public function test_never_returns_a_score_or_a_safety_verdict(): void
    {
        $json = $this->getJson('/api/v1/site-screening?city_id=' . $this->site()->id . '&ha=1')->assertOk()->json();

        $keys = [];
        array_walk_recursive($json, function ($v, $k) use (&$keys) {
            $keys[] = (string) $k;
        });
        foreach ($keys as $key) {
            $this->assertDoesNotMatchRegularExpression('/score|safe|buildable|suitab|grade|rating/i', $key);
        }
    }

    public function test_missing_soil_is_reported_not_guessed(): void
    {
        $city = $this->site(withSoil: false, heavyDays: 0);

        $res = $this->getJson("/api/v1/site-screening?city_id={$city->id}&ha=1")->assertOk()
            ->assertJsonPath('soil', null)
            ->assertJsonPath('erosion', null);

        $this->assertSame([], array_column($res->json('concerns'), 'code')); // 0 heavy-rain days: low level
        $this->assertContains('soil', array_column($res->json('not_assessed'), 'code'));
    }

    public function test_validation_and_stateless_access(): void
    {
        $this->getJson('/api/v1/site-screening')->assertStatus(422)->assertJsonValidationErrors(['city_id', 'ha']);
        $this->getJson('/api/v1/site-screening?city_id=999&ha=1')->assertStatus(422);
        $city = $this->site();
        $this->getJson("/api/v1/site-screening?city_id={$city->id}&ha=5000")->assertStatus(422)->assertJsonValidationErrors(['ha']);

        $res = $this->getJson("/api/v1/site-screening?city_id={$city->id}&ha=1", ['Origin' => 'http://localhost:8080'])->assertOk();
        $this->assertSame('http://localhost:8080', $res->headers->get('Access-Control-Allow-Origin'));
        $this->assertSame([], $res->headers->getCookies());
    }
}
