<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\ClimateIndicator;
use App\Services\NasaPowerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** GET /api/plan: the rotation planner endpoint. */
class PlanApiTest extends TestCase
{
    use FakesNasa, RefreshDatabase;

    /** Agadir with its real monthly record (saved NASA response) and 45 seasons of season indicators. */
    private function cityWithSeasons(): City
    {
        $this->fakeNasaUp();
        $city = $this->agadir();
        app(NasaPowerService::class)->sync($city);   // monthly fixture (also stores season_gwetroot)

        $rows = [];
        foreach (range(1982, 2026) as $i => $y) {
            foreach ([
                'season_rain' => 220 + ($i % 4) * 60,             // 220–400 mm
                'spring_heat_days' => 6 + intdiv($i, 5),           // rising: 6 → 14
                'frost_days' => 0,
                'season_dry_spell' => 25 + ($i % 3) * 5,
            ] as $name => $value) {
                $rows[] = ['city_id' => $city->id, 'year' => $y, 'indicator' => $name, 'value' => $value, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        ClimateIndicator::insert($rows);
        Http::assertSentCount(1);

        return $city;
    }

    private function planUrl(City $city, array $over = []): string
    {
        return '/api/plan?' . http_build_query($over + [
            'city_id' => $city->id, 'texture' => 'loam', 'ph' => 7.8, 'om' => 'low', 'soil_source' => 'soilgrids',
            'last' => 'durum_wheat', 'before' => 'soft_wheat', 'irrigated' => 0, 'w_soil' => 50, 'w_water' => 70, 'w_stability' => 50,
        ]);
    }

    public function test_returns_three_explained_rotations_and_every_rejected_sequence(): void
    {
        $city = $this->cityWithSeasons();

        $res = $this->getJson($this->planUrl($city))->assertOk();

        $res->assertJsonCount(3, 'rotations')
            ->assertJsonPath('city.name', 'Agadir')
            ->assertJsonPath('rotations.0.rank', 1)
            ->assertJsonCount(3, 'rotations.0.sequence')
            ->assertJsonCount(3, 'seasons')
            ->assertJsonStructure(['rotations' => [['score', 'criteria' => ['soil', 'water', 'resilience', 'stability'],
                'scenarios' => ['dry', 'normal', 'hot'], 'range', 'explanation', 'confidence' => ['level', 'label', 'text']]],
                'why_not', 'rejected' => ['count', 'items', 'reasons'], 'climate' => ['season_rain', 'spring_heat_days', 'frost_days'], 'caveat']);

        $n = count(config('crops.crops'));
        $this->assertSame($n ** 3, $res->json('accepted_count') + $res->json('rejected.count'));

        // After two wheat seasons, no plan starts with a cereal, and the first sentence says why.
        $first = $res->json('rotations.0');
        $this->assertNotSame('cereal', config('crops.crops.' . $first['sequence'][0] . '.family'));
        $this->assertStringContainsString('vos deux saisons de céréales', $first['explanation'][0]);
        $this->assertGreaterThanOrEqual(2, count($first['explanation']));
        $this->assertLessThanOrEqual(4, count($first['explanation']));
        $this->assertContains($first['confidence']['level'], ['high', 'medium']);

        // Scores are ordered, the range is the dry / normal / hot spread.
        $scores = array_column($res->json('rotations'), 'score');
        $sorted = $scores;
        rsort($sorted);
        $this->assertSame($sorted, $scores);
        $this->assertSame([min($first['scenarios']), max($first['scenarios'])], $first['range']);

        // Every rejected sequence points to translated reasons.
        $item = $res->json('rejected.items.0');
        foreach ($item['r'] as $id) {
            $this->assertNotEmpty($res->json("rejected.reasons.$id"));
        }
        $this->assertStringContainsString('irrigation', $res->json('why_not.maize.text'));

        Http::assertSentCount(1); // planning read the database only
    }

    public function test_sentences_follow_the_language(): void
    {
        $city = $this->cityWithSeasons();
        $city->update(['name_ar' => 'أكادير']);

        $res = $this->withSession(['locale' => 'ary'])->getJson($this->planUrl($city))->assertOk();

        $res->assertJsonPath('city.name', 'أكادير');
        $this->assertStringContainsString('جوج عوام ديال الزرع', $res->json('rotations.0.explanation.0'));
        $this->assertSame(__('ui.conf_level_' . $res->json('rotations.0.confidence.level'), [], 'ary'), $res->json('rotations.0.confidence.label'));
    }

    public function test_irrigated_fields_can_use_irrigated_only_crops_and_show_irrigation_needs(): void
    {
        $city = $this->cityWithSeasons();

        $res = $this->getJson($this->planUrl($city, ['irrigated' => 1, 'last' => 'chickpea', 'before' => 'barley']))->assertOk();

        $this->assertArrayNotHasKey('maize', array_filter($res->json('why_not'), fn ($w) => str_contains($w['text'], 'pluvial')));
        $this->assertStringContainsString('mm', implode(' ', array_filter($res->json('rotations.0.water'))));
    }

    public function test_soil_left_blank_gives_low_confidence(): void
    {
        $city = $this->cityWithSeasons();

        $res = $this->getJson($this->planUrl($city, ['texture' => null, 'ph' => null, 'soil_source' => 'none']))->assertOk();

        $res->assertJsonPath('rotations.0.confidence.level', 'low')
            ->assertJsonPath('inputs.soil_source', 'none');
    }

    public function test_a_lab_organic_matter_result_sets_the_class(): void
    {
        $city = $this->cityWithSeasons();

        $this->getJson($this->planUrl($city, ['om' => 'high', 'om_pct' => 0.6]))->assertOk()->assertJsonPath('inputs.organic_matter', 'low');
        $this->getJson($this->planUrl($city, ['om' => 'low', 'om_pct' => 3.1]))->assertOk()->assertJsonPath('inputs.organic_matter', 'high');
    }

    public function test_validation_errors_are_translated(): void
    {
        $city = $this->cityWithSeasons();

        $this->getJson($this->planUrl($city, ['texture' => 'moon_dust', 'w_soil' => 150]))
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'texture' => 'La valeur choisie pour texture du sol n’est pas valide.',
                'w_soil' => 'Le champ priorité santé du sol doit être entre 0 et 100.',
            ]);

        $this->withSession(['locale' => 'ar'])->getJson('/api/plan')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['city_id' => 'حقل المدينة مطلوب.']);

        $this->withSession(['locale' => 'ary'])->getJson($this->planUrl($city, ['last' => 'banana']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['last' => 'القيمة اللي ختاريتي لـ الزريعة ديال العام اللي فات ما صالحاش.']);
    }

    public function test_nasa_down_without_data_returns_a_translated_502(): void
    {
        $this->fakeNasaDown();
        $city = $this->agadir();

        $this->withSession(['locale' => 'ary'])->getJson($this->planUrl($city))
            ->assertStatus(502)
            ->assertExactJson(['message' => __('ui.err_api', [], 'ary')]);
        Http::assertSentCount(1); // one attempt, no retries during a request
    }

    public function test_too_few_seasons_returns_a_clean_502(): void
    {
        // Real fixtures: the daily record covers 1981–1990 only, so there are 9 complete rain seasons (< 10).
        $this->fakeNasaUp();
        $city = $this->agadir();
        $this->artisan('climate:sync', ['--city' => 'Agadir'])->assertSuccessful();

        $this->getJson($this->planUrl($city))
            ->assertStatus(502)
            ->assertExactJson(['message' => __('ui.err_plan_data', [], 'fr')]);
    }

    public function test_the_shared_plan_url_opens_the_planner_on_that_field(): void
    {
        $city = $this->cityWithSeasons();
        $field = City::create(['name' => 'Point 31.50, -8.13', 'latitude' => 31.5, 'longitude' => -8.125, 'is_preset' => false]);

        $this->get("/legacy/planner?city={$city->id}&texture=loam&last=durum_wheat&plan=1")
            ->assertOk()
            ->assertSee('value="' . $city->id . '" data-lat="30.4278" data-lon="-9.5981" selected', false);

        // A field (non-preset) is listed only when the shared URL points to it.
        $this->get("/legacy/planner?city={$field->id}&plan=1")->assertOk()->assertSee('Parcelle (31,50 ; −8,13)');
        $this->get('/legacy/planner')->assertOk()->assertDontSee('Parcelle (31,50');
    }

    public function test_pages_render_in_the_three_languages(): void
    {
        foreach (['fr' => 'Planificateur de rotation', 'ar' => 'مخطط الدورة الزراعية', 'ary' => 'مخطط الدورة'] as $locale => $title) {
            $this->withSession(['locale' => $locale])->get('/legacy/planner')->assertOk()->assertSee($title);
            $this->withSession(['locale' => $locale])->get('/legacy')->assertOk()->assertSee('Field Shift');
            $this->withSession(['locale' => $locale])->get('/legacy/climate-detective')->assertOk();
            $this->withSession(['locale' => $locale])->get('/legacy/map')->assertOk();
        }
        $this->withSession(['locale' => 'ary'])->get('/legacy/planner')->assertSee('dir="rtl"', false);
    }
}
