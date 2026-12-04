<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\ClimateData;
use App\Models\ClimateIndicator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClimateSyncCommandTest extends TestCase
{
    use FakesNasa, RefreshDatabase;

    public function test_syncs_monthly_data_and_farmer_indicators(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();

        $this->artisan('climate:sync', ['--city' => 'Agadir'])
            ->expectsOutputToContain('2196 months stored, farmer + season indicators for 10 years')
            ->assertSuccessful();

        // 549 months × 4 parameters in the saved response (RH2M, WS2M, ALLSKY_SFC_SW_DWN are not in this 2026-11-14 fixture)
        // + 120 months × 2 monthly means of daily Tmax / Tmin (1981–1990 daily fixture)
        $this->assertSame(2196 + 240, ClimateData::where('city_id', $city->id)->count());
        // 10 years × 3 farmer indicators + 45 seasons of root-zone wetness (monthly) + 9 or 10 seasons × 4 daily season indicators
        // + 10 years of heavy-rain days (land check)
        $this->assertSame(30 + 45 + 9 + 10 + 9 + 9 + 10, ClimateIndicator::where('city_id', $city->id)->count());

        // Values checked independently in Python against the same daily data.
        $v = fn ($ind) => ClimateIndicator::where(['city_id' => $city->id, 'year' => 1981, 'indicator' => $ind])->value('value');
        $this->assertSame(56.0, $v('hot_days'));
        $this->assertSame(342.0, $v('dry_days'));
        $this->assertSame(150.0, $v('max_dry_spell'));

        // Precipitation is stored in mm per month (mm/day × days in month); fill values are not stored.
        $jan1981 = ClimateData::where(['city_id' => $city->id, 'parameter' => 'PRECTOTCORR'])->orderBy('recorded_at')->first();
        $raw = $this->fixture('power_monthly_agadir_1981_2026.json')['properties']['parameter']['PRECTOTCORR']['198101'];
        $this->assertEqualsWithDelta($raw * 31, $jan1981->value, 0.01);
        $this->assertSame(0, ClimateData::where('value', '<=', -990)->count());
    }

    public function test_reports_failures_without_stopping_other_cities(): void
    {
        $this->fakeNasaDown();
        $this->agadir();
        City::create(['name' => 'Safi', 'latitude' => 32.2994, 'longitude' => -9.2372]);

        $this->artisan('climate:sync')
            ->expectsOutputToContain('2 of 2 cities failed')
            ->assertFailed();
    }

    public function test_unknown_city_fails_cleanly(): void
    {
        $this->artisan('climate:sync', ['--city' => 'Atlantis'])
            ->expectsOutputToContain('City not found: Atlantis')
            ->assertFailed();
    }
}
