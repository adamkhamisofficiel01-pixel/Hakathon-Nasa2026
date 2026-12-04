<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\SoilProfile;
use App\Services\SoilGridsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SoilSyncCommandTest extends TestCase
{
    use FakesSoilGrids, RefreshDatabase;

    private function marrakech(): City
    {
        return City::create(['name' => 'Marrakech', 'name_ar' => 'مراكش', 'latitude' => 31.6295, 'longitude' => -7.9811]);
    }

    public function test_masked_city_centre_falls_back_to_nearby_farmland(): void
    {
        $this->fakeSoilGridsUp();
        $city = $this->marrakech();

        $this->artisan('soil:sync', ['--city' => 'Marrakech'])
            ->expectsOutputToContain('the centre is masked')
            ->assertSuccessful();

        $p = SoilProfile::where('city_id', $city->id)->sole();
        $this->assertSame('sandy_clay_loam', $p->texture_class);
        $this->assertSame(22.5, $p->clay);
        $this->assertSame(7.93, $p->ph);
        $this->assertSame(1.06, $p->nitrogen);
        $this->assertSame(31.6795, $p->sample_lat); // 0.05° north: the first nearby point tried
        $this->assertSame('SoilGrids 250 m', $p->source);
        $this->assertCount(2, $this->soilGridsRequests());   // centre (masked), then north

        // The request asks for the six properties, three depths and the mean, with repeated keys.
        $url = $this->soilGridsRequests()[0][0]->url();
        foreach (['property=clay', 'property=phh2o', 'property=nitrogen', 'depth=0-5cm', 'depth=15-30cm', 'value=mean'] as $part) {
            $this->assertStringContainsString($part, $url);
        }
    }

    public function test_stored_profiles_are_not_fetched_again_unless_forced(): void
    {
        $this->fakeSoilGridsUp();
        $this->marrakech();

        $this->artisan('soil:sync')->assertSuccessful();
        $this->artisan('soil:sync')->expectsOutputToContain('already stored')->assertSuccessful();
        $this->assertCount(2, $this->soilGridsRequests());

        $this->artisan('soil:sync', ['--force' => true])->assertSuccessful();
        $this->assertCount(4, $this->soilGridsRequests());
    }

    public function test_soilgrids_down_fails_cleanly_and_stores_nothing(): void
    {
        $this->fakeSoilGridsDown();
        $this->marrakech();

        $this->artisan('soil:sync')
            ->expectsOutputToContain('failed')
            ->expectsOutputToContain('1 of 1 cities have no soil profile')
            ->assertFailed();

        $this->assertSame(0, SoilProfile::count());
    }

    public function test_presented_soil_has_texture_ph_and_organic_matter_class(): void
    {
        $this->fakeSoilGridsUp();
        $city = $this->marrakech();
        app(SoilGridsService::class)->sync($city);

        $soil = app(SoilGridsService::class)->present($city);

        $this->assertSame('sandy_clay_loam', $soil['texture']);
        $this->assertSame('medium', $soil['texture_group']);
        $this->assertSame(7.9, $soil['ph']);
        $this->assertSame('medium', $soil['organic_matter']);   // SOC 7.07 g/kg → 1.2 % organic matter
        $this->assertSame(1.2, $soil['om_percent']);
        $this->assertSame('SoilGrids 250 m', $soil['source']);
    }

    public function test_only_preset_cities_are_synced_by_default(): void
    {
        $this->fakeSoilGridsUp();
        $this->marrakech();
        City::create(['name' => 'Point 31.50, -8.13', 'latitude' => 31.5, 'longitude' => -8.125, 'is_preset' => false]);

        $this->artisan('soil:sync')->assertSuccessful();

        $this->assertSame(1, SoilProfile::count());
        Http::assertSentCount(2);
    }
}
