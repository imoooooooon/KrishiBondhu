<?php

namespace Tests\Feature\BreedingChecks;

use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use App\Services\BreedingCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** F9 spec §5, §6, §8, §15, §17 T10, T11, T19: the farmer's check page, who may use it, and what each viewer sees. */
class BreedingCheckPageTest extends TestCase
{
    use BreedingHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function sendCheck(User $farmer, array $form)
    {
        return $this->actingAs($farmer)->from(route('breeding-check.create'))->post(route('breeding-check.store'), $form);
    }

    public function test_the_owner_sees_names_and_paths_and_nothing_is_saved(): void
    {
        $farmer = $this->farmer();
        $g = $this->bull($farmer, ['nickname' => 'Sultan']);
        $cow = $this->link($this->cow($farmer, ['nickname' => 'Moni']), $this->link($this->cow($farmer), null, $g));
        $bull = $this->link($this->bull($farmer, ['nickname' => 'Badshah']), null, $g);
        $versions = Cattle::pluck('version', 'id')->all();

        $this->actingAs($farmer)->get(route('breeding-check.create', ['cattle' => $cow->id]))->assertOk()
            ->assertSee('value="'.$cow->id.'" selected', false)->assertSee('Badshah')->assertDontSee('Recorded relationship found');

        $this->sendCheck($farmer, ['cow_id' => $cow->id, 'sire_mode' => 'linked', 'sire_id' => $bull->id])->assertOk()
            ->assertSeeInOrder(['Moni', 'Badshah', 'Recorded relationship found'])
            ->assertSee('Sultan ('.$g->displayId().') appears in both families: the cow’s mother’s father; the bull’s father.')
            ->assertSee('The bull’s mother is not recorded, so that branch ends here.')
            ->assertSee('Nothing was saved.');
        $this->assertSame($versions, Cattle::pluck('version', 'id')->all(), 'a check changes no record');
    }

    public function test_external_reference_and_the_profile_link(): void
    {
        $farmer = $this->farmer();
        $cow = $this->fullFamily($this->cow($farmer));

        $this->sendCheck($farmer, ['cow_id' => $cow->id, 'sire_mode' => 'external', 'sire_reference' => '  DEMO-SEMEN-09 ', 'sire_id' => 999])
            ->assertOk()->assertSee('Family records are incomplete')->assertSee('DEMO-SEMEN-09 (external)')
            ->assertSee('The sire has no linked family record, so his family could not be compared.');

        // The F6 profile links here with the cow chosen, and the link is no longer marked "Planned".
        $this->actingAs($farmer)->get(route('cattle.show', $cow))
            ->assertSee(route('breeding-check.create', ['cattle' => $cow->id]), false);
    }

    public function test_t10_invalid_pairs_and_foreign_animals_get_the_same_plain_errors(): void
    {
        $farmer = $this->farmer();
        $cow = $this->cow($farmer);
        $bull = $this->bull($farmer);
        $other = $this->farmer();
        $foreignCow = $this->cow($other, ['nickname' => 'Secret']);
        $foreignBull = $this->bull($other);

        $cases = [
            [['cow_id' => $foreignCow->id, 'sire_mode' => 'linked', 'sire_id' => $bull->id], 'cow_id', 'Choose one of your active cows.'],
            [['cow_id' => $bull->id, 'sire_mode' => 'linked', 'sire_id' => $bull->id], 'cow_id', 'Choose one of your active cows.'], // a male as the cow
            [['cow_id' => $this->cow($farmer, ['archived_at' => now()])->id, 'sire_mode' => 'linked', 'sire_id' => $bull->id], 'cow_id', 'Choose one of your active cows.'],
            [['cow_id' => $cow->id, 'sire_mode' => 'linked', 'sire_id' => $foreignBull->id], 'sire_id', 'Choose one of your recorded bulls.'],
            [['cow_id' => $cow->id, 'sire_mode' => 'linked', 'sire_id' => $cow->id], 'sire_id', 'Choose one of your recorded bulls.'], // the same animal twice
            [['cow_id' => $cow->id, 'sire_mode' => 'linked'], 'sire_id', 'Choose one of your recorded bulls.'],
            [['cow_id' => $cow->id, 'sire_mode' => 'both'], 'sire_mode', null],
            [['cow_id' => $cow->id, 'sire_mode' => 'external', 'sire_reference' => 'x'], 'sire_reference', null],
        ];
        foreach ($cases as [$form, $field, $message]) {
            $response = $this->sendCheck($farmer, $form)->assertSessionHasErrors($field);
            if ($message) {
                $response->assertSessionHasErrors([$field => $message]);
            }
        }
        $this->sendCheck($farmer, ['cow_id' => $foreignCow->id, 'sire_mode' => 'linked', 'sire_id' => $bull->id]);
        $this->actingAs($farmer)->get(route('breeding-check.create'))->assertDontSee('Secret');
    }

    public function test_t11_who_may_use_the_page_and_what_a_limited_viewer_sees(): void
    {
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $this->actingAs($agent)->get(route('breeding-check.create'))->assertOk()->assertSee('Breeding checks are for a farmer’s own herd')->assertDontSee('name="cow_id"', false);
        $this->actingAs($agent)->post(route('breeding-check.store'), ['cow_id' => 1, 'sire_mode' => 'external', 'sire_reference' => 'S-1'])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get(route('breeding-check.create'))->assertRedirect(route('login'));

        // The agent's projection (used by F7's form for a shared cow): findings only, no ancestor names, ids or paths.
        $farmer = $this->farmer();
        $g = $this->bull($farmer, ['nickname' => 'Sultan']);
        $cow = $this->link($this->cow($farmer), $this->link($this->cow($farmer), null, $g));
        $bull = $this->link($this->bull($farmer), null, $g);
        $result = app(BreedingCheckService::class)->assess($cow, $bull);
        $limited = json_encode(app(BreedingCheckService::class)->summaryFor($result, owner: false), JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('The recorded families share an ancestor.', $limited);
        $this->assertStringContainsString('Some of the bull’s family records are missing.', $limited);
        foreach (['Sultan', $g->displayId(), 'mother’s father'] as $private) {
            $this->assertStringNotContainsString($private, $limited);
        }
    }

    public function test_t19_bangla_page(): void
    {
        $farmer = $this->farmer();
        $farmer->forceFill(['locale' => 'bn'])->save();
        $father = $this->bull($farmer);
        $cow = $this->link($this->cow($farmer), null, $father);

        $this->actingAs($farmer)->post(route('breeding-check.store'), ['cow_id' => $cow->id, 'sire_mode' => 'linked', 'sire_id' => $father->id])
            ->assertOk()->assertSee('রেকর্ডে আত্মীয়তার সম্পর্ক পাওয়া গেছে')->assertSee('বংশের কিছু তথ্য রেকর্ডে নেই');
    }

    public function test_checks_are_rate_limited(): void
    {
        $farmer = $this->farmer();
        $cow = $this->cow($farmer);
        for ($i = 0; $i < 30; $i++) {
            $this->sendCheck($farmer, ['cow_id' => $cow->id, 'sire_mode' => 'external', 'sire_reference' => 'S-'.$i]);
        }
        $this->sendCheck($farmer, ['cow_id' => $cow->id, 'sire_mode' => 'external', 'sire_reference' => 'S-x'])->assertStatus(429);
    }
}
