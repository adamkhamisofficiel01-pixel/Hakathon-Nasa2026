<?php

namespace Tests\Feature;

use App\Models\ClimateData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TrendApiTest extends TestCase
{
    use FakesNasa, RefreshDatabase;

    public function test_returns_the_full_record_trend_for_a_city(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();

        $res = $this->getJson("/api/trend?city_id={$city->id}");

        $res->assertOk()
            ->assertJsonPath('city.name', 'Agadir')
            ->assertJsonPath('period.from', 1981)
            ->assertJsonPath('period.to', 2025)              // 2026 is incomplete in the saved response
            ->assertJsonPath('baseline.from', 1991)
            ->assertJsonPath('baseline.to', 2020)
            ->assertJsonPath('temperature.slope_per_decade', 0.19)
            ->assertJsonPath('temperature.p_value', 0.0048)
            ->assertJsonPath('temperature.confidence', 'strong')
            ->assertJsonPath('precipitation.pct_per_decade', -2.4)
            ->assertJsonPath('precipitation.confidence', 'none')
            ->assertJsonPath('indicators', null)              // daily data not synced yet
            ->assertJsonCount(45, 'temperature.series')
            ->assertJsonCount(45, 'temperature.anomalies')
            ->assertJsonPath('source', 'NASA POWER – T2M, PRECTOTCORR');

        $this->assertStringContainsString('Agadir', $res->json('temperature.sentence'));
        $this->assertStringContainsString('hasard', $res->json('temperature.sentence'));
        $this->assertNotEmpty($res->json('caveat'));

        // 549 months (Jan 1981 – Sep 2026) × 4 parameters are stored for later requests.
        $this->assertSame(2196, ClimateData::where('city_id', $city->id)->count());
    }

    public function test_reads_the_database_first_and_calls_nasa_only_once(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();

        $this->getJson("/api/trend?city_id={$city->id}")->assertOk();
        $this->getJson("/api/trend?city_id={$city->id}")->assertOk();

        Http::assertSentCount(1);
    }

    public function test_old_stored_data_is_served_without_calling_nasa(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();
        $this->getJson("/api/trend?city_id={$city->id}")->assertOk();
        Http::assertSentCount(1);

        $this->travel(400)->days();   // however old, stored data is served; only climate:sync refreshes it
        \Illuminate\Support\Facades\Cache::flush();

        $this->getJson("/api/trend?city_id={$city->id}")
            ->assertOk()
            ->assertJsonPath('period.to', 2025);
        Http::assertSentCount(1);
    }

    public function test_on_demand_fetch_is_a_single_attempt(): void
    {
        $this->fakeNasaDown();
        $city = $this->agadir();

        $this->getJson("/api/trend?city_id={$city->id}")->assertStatus(502);
        Http::assertSentCount(1);   // no retries during a web request
    }

    public function test_city_names_are_arabic_in_arabic_and_darija(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();
        $city->update(['name_ar' => 'أكادير']);

        $res = $this->withSession(['locale' => 'ary'])->getJson("/api/trend?city_id={$city->id}")->assertOk();
        $res->assertJsonPath('city.name', 'أكادير');
        $this->assertStringContainsString('أكادير', $res->json('temperature.sentence'));

        $this->withSession(['locale' => 'fr'])->getJson("/api/trend?city_id={$city->id}")
            ->assertJsonPath('city.name', 'Agadir');
    }

    public function test_french_sentences_use_a_decimal_comma(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();

        $this->assertStringContainsString('0,2 °C', $this->getJson("/api/trend?city_id={$city->id}")->json('temperature.sentence'));
    }

    public function test_nasa_down_without_stored_data_returns_a_translated_502(): void
    {
        $this->fakeNasaDown();
        $city = $this->agadir();

        $this->getJson("/api/trend?city_id={$city->id}")
            ->assertStatus(502)
            ->assertExactJson(['message' => __('ui.err_api', [], 'fr')]);

        $this->withSession(['locale' => 'ary'])
            ->getJson("/api/trend?city_id={$city->id}")
            ->assertStatus(502)
            ->assertExactJson(['message' => __('ui.err_api', [], 'ary')]);
    }

    public function test_sentences_follow_the_selected_language(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();

        $ary = $this->withSession(['locale' => 'ary'])->getJson("/api/trend?city_id={$city->id}");
        $this->assertStringContainsString('سخنات', $ary->json('temperature.sentence'));
        $this->assertSame(__('ui.badge_strong', [], 'ary'), $ary->json('temperature.confidence_label'));
    }

    public function test_includes_farmer_indicators_once_daily_data_is_synced(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();
        Artisan::call('climate:sync', ['--city' => 'Agadir']);

        $res = $this->getJson("/api/trend?city_id={$city->id}")->assertOk();

        foreach (['hot_days', 'dry_days', 'max_dry_spell'] as $name) {
            $res->assertJsonPath("indicators.$name.unit", 'days')
                ->assertJsonCount(10, "indicators.$name.series");   // the daily fixture covers 1981–1990
            $this->assertNotEmpty($res->json("indicators.$name.sentence"));
        }
        $res->assertJsonPath('indicators.hot_days.series.0', ['year' => 1981, 'value' => 56]);
    }

    public function test_validation_errors_are_translated(): void
    {
        $this->getJson('/api/trend')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['city_id' => 'Le champ ville est obligatoire.']);

        $this->getJson('/api/trend?city_id=999')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['city_id' => 'La valeur choisie pour ville n’existe pas.']);

        $this->withSession(['locale' => 'ar'])->getJson('/api/trend')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['city_id' => 'حقل المدينة مطلوب.']);
    }
}
