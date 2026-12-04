<?php

namespace Tests\Feature;

use App\Models\City;
use App\Services\NasaPowerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** GET /api/trends/map: every city's trend, from the database only. */
class MapApiTest extends TestCase
{
    use FakesNasa, RefreshDatabase;

    public function test_returns_every_city_and_never_calls_nasa(): void
    {
        $this->fakeNasaUp();
        $agadir = $this->agadir();
        $empty = City::create(['name' => 'Zagora', 'region' => 'Drâa-Tafilalet', 'latitude' => 30.3324, 'longitude' => -5.8384]);
        app(NasaPowerService::class)->sync($agadir);
        Http::assertSentCount(1);

        $res = $this->getJson('/api/trends/map')->assertOk()->assertJsonCount(2, 'cities');

        Http::assertSentCount(1); // the map did not fetch anything

        $cities = collect($res->json('cities'))->keyBy('name');
        $this->assertSame(0.19, $cities['Agadir']['temperature']['slope_per_decade']);
        $this->assertSame('strong', $cities['Agadir']['temperature']['confidence']);
        $this->assertSame(-2.4, $cities['Agadir']['precipitation']['pct_per_decade']);
        $this->assertSame(['from' => 1981, 'to' => 2025], $cities['Agadir']['period']);

        // A city without stored data is listed with no trend (shown as "no data"), not with zeros.
        $this->assertNull($cities['Zagora']['temperature']);
        $this->assertNull($cities['Zagora']['period']);
        $this->assertSame($empty->id, $cities['Zagora']['id']);
    }

    public function test_map_cache_is_refreshed_after_a_sync(): void
    {
        $this->fakeNasaUp();
        $agadir = $this->agadir();

        $this->getJson('/api/trends/map')->assertJsonPath('cities.0.temperature', null);

        app(NasaPowerService::class)->sync($agadir);

        $this->getJson('/api/trends/map')->assertJsonPath('cities.0.temperature.confidence', 'strong');
    }
}
