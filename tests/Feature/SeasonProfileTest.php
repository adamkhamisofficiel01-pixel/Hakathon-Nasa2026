<?php

namespace Tests\Feature;

use App\Models\ClimateIndicator;
use App\Services\NasaPowerService;
use App\Services\SeasonIndicators;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** NasaPowerService::seasonProfile(): the "changing conditions" input of the planner. */
class SeasonProfileTest extends TestCase
{
    use FakesNasa, RefreshDatabase;

    public function test_profile_from_synced_data(): void
    {
        $this->fakeNasaUp();
        $city = $this->agadir();
        Artisan::call('climate:sync', ['--city' => 'Agadir']);
        Http::assertSentCount(2);

        $profile = app(NasaPowerService::class)->seasonProfile($city);
        Http::assertSentCount(2); // database only

        $this->assertSame(SeasonIndicators::NAMES, array_keys($profile));

        // Root-zone wetness comes from the monthly record: 45 seasons (harvest 1982 → 2026).
        $wet = $profile['season_gwetroot'];
        $this->assertSame(45, $wet['n']);
        $this->assertSame([1982, 2026], [$wet['from'], $wet['to']]);
        $this->assertSame(20, $wet['bad_percentile']);                 // a dry year has LOW wetness
        $this->assertSame($wet['p20'], $wet['bad_year']);
        $this->assertLessThanOrEqual($wet['median'], $wet['bad_year']);
        $this->assertSame([2017, 2026], [$wet['recent_from'], $wet['recent_to']]);
        $this->assertNotNull($wet['baseline_mean']);
        $this->assertContains($wet['confidence'], ['strong', 'evidence', 'none']);

        // Spring heat: 10 seasons in the daily fixture (1981–1990); a bad year has MORE heat days.
        $heat = $profile['spring_heat_days'];
        $this->assertSame(10, $heat['n']);
        $this->assertSame(80, $heat['bad_percentile']);
        $this->assertSame($heat['p80'], $heat['bad_year']);
        $this->assertNull($heat['baseline_mean']);                     // no 1991–2020 data in the fixture

        // Season rain has only 9 complete seasons in the fixture (1982–1990): not enough for a profile.
        $this->assertNull($profile['season_rain']);
        $this->assertSame(9, ClimateIndicator::where(['city_id' => $city->id, 'indicator' => 'season_rain'])->count());
    }

    public function test_profile_is_empty_without_data_and_never_calls_nasa(): void
    {
        $this->fakeNasaDown();
        $city = $this->agadir();

        $profile = app(NasaPowerService::class)->seasonProfile($city);

        $this->assertSame(array_fill_keys(SeasonIndicators::NAMES, null), $profile);
        Http::assertNothingSent();
    }
}
