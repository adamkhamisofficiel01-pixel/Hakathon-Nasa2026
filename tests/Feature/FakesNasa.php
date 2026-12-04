<?php

namespace Tests\Feature;

use App\Models\City;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Network calls are faked with saved real NASA POWER responses (tests/Fixtures):
 * - power_monthly_agadir_1981_2026.json: monthly T2M, PRECTOTCORR, GWETROOT, GWETTOP for Agadir, fetched 2026-11-14
 *   (the last months of 2026 are -999 fill values, so 2025 is the last complete year)
 * - power_daily_agadir_1981_1990.json: daily T2M_MAX, T2M_MIN, PRECTOTCORR for Agadir, 1981–1990 (fetched 2026-11-14)
 */
trait FakesNasa
{
    protected function fixture(string $name): array
    {
        return json_decode(file_get_contents(base_path("tests/Fixtures/$name")), true);
    }

    protected function fakeNasaUp(): void
    {
        Sleep::fake();
        Http::preventStrayRequests();
        Http::fake([
            'power.larc.nasa.gov/api/temporal/monthly/*' => Http::response($this->fixture('power_monthly_agadir_1981_2026.json')),
            'power.larc.nasa.gov/api/temporal/daily/*' => Http::response($this->fixture('power_daily_agadir_1981_1990.json')),
        ]);
    }

    protected function fakeNasaDown(): void
    {
        Sleep::fake(); // the client retries 3 times; do not actually wait
        Http::preventStrayRequests();
        Http::fake(['power.larc.nasa.gov/*' => Http::response('Service Unavailable', 503)]);
    }

    protected function agadir(): City
    {
        return City::create(['name' => 'Agadir', 'region' => 'Souss-Massa', 'latitude' => 30.4278, 'longitude' => -9.5981]);
    }
}
