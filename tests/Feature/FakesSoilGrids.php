<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * SoilGrids calls are faked with saved real responses (tests/Fixtures, fetched 2026-11-14):
 * - soilgrids_marrakech_centre_masked.json: the centre of Marrakech (urban: every value is null)
 * - soilgrids_marrakech_north_5km.json: farmland 0.05° north of it (sandy clay loam, pH 7.9)
 * Any point north of the city centre gets the farmland answer; any other point gets the masked one.
 */
trait FakesSoilGrids
{
    protected function soilFixture(string $name): array
    {
        return json_decode(file_get_contents(base_path("tests/Fixtures/$name")), true);
    }

    protected function fakeSoilGridsUp(): void
    {
        Sleep::fake();
        Http::fake([
            'rest.isric.org/*' => function (Request $request) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);

                return Http::response($this->soilFixture((float) $q['lat'] > 31.65
                    ? 'soilgrids_marrakech_north_5km.json'
                    : 'soilgrids_marrakech_centre_masked.json'));
            },
        ]);
    }

    protected function fakeSoilGridsDown(): void
    {
        Sleep::fake();
        Http::fake(['rest.isric.org/*' => Http::response('Service Unavailable', 503)]);
    }

    /** Requests sent to SoilGrids so far. */
    protected function soilGridsRequests(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'rest.isric.org'))->all();
    }
}
