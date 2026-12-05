<?php

namespace Tests\Feature\Lineage;

use App\Exceptions\CattleConflictException;
use App\Models\Cattle;
use App\Services\LineageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** F8 spec §17 A01–A06, A12 and A15: linking parents, slot replacement, the rules and the version check. */
class ParentLinkTest extends TestCase
{
    use LineageHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a01_link_a_mother_and_father_in_one_save(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20, ['nickname' => 'Chhoto']);
        $moni = $this->cow($karim, 1650, ['nickname' => 'Moni']);
        $sultan = $this->bull($karim, 4000, ['nickname' => 'Sultan']);

        $this->putParents($karim, $calf, ['link', $moni->id], ['kb', $sultan->displayId()])
            ->assertRedirect(route('cattle.family-tree', $calf))
            ->assertSessionHas('status', 'Parents saved.');

        $calf = $calf->fresh();
        $this->assertSame([$moni->id, $sultan->id], [$calf->mother_id, $calf->father_id]);
        $this->assertSame(2, $calf->version, 'one save, one version step');
        $this->assertSame([1, 1], [$moni->fresh()->version, $sultan->fresh()->version], 'the parents themselves do not change');

        // Both parents open the right profiles, and each lists the calf once.
        $this->actingAs($karim)->get(route('cattle.family-tree', $calf))->assertOk()
            ->assertSee(route('cattle.show', $moni), false)->assertSee($moni->displayId())
            ->assertSee(route('cattle.show', $sultan), false)->assertSee($sultan->displayId());
        foreach ([$moni, $sultan] as $parent) {
            $page = $this->actingAs($karim)->get(route('cattle.family-tree', $parent))->assertOk();
            $this->assertSame([$calf->id], $page->viewData('calves')->pluck('id')->all());
        }
    }

    public function test_a02_existing_text_is_kept_as_an_external_reference_and_nothing_is_guessed(): void
    {
        $karim = $this->farmer();
        $moni = $this->cow($karim, 1650, ['nickname' => 'Moni']);
        $calf = $this->cow($karim, 20, ['mother_details' => 'Moni', 'father_details' => 'Semen S-12']);
        $blank = $this->cow($karim, 30, ['mother_details' => '   ']);

        $this->assertNull($calf->mother_id, 'a matching nickname is never linked automatically');
        $this->assertSame(['external', 'external'], [$calf->parentState('mother'), $calf->parentState('father')]);
        $this->assertSame('unknown', $blank->parentState('mother'), 'only spaces counts as not recorded');

        $this->actingAs($karim)->get(route('cattle.show', $calf))->assertOk()
            ->assertSee('Semen S-12')->assertSee('External reference, not a linked herd record')
            ->assertDontSee(route('cattle.show', $moni), false);
        $this->actingAs($karim)->get(route('cattle.show', $blank))->assertSee('Not recorded');
    }

    public function test_a03_replace_keep_and_clear_each_slot_separately(): void
    {
        $karim = $this->farmer();
        $moni = $this->cow($karim, 1650);
        $sultan = $this->bull($karim, 4000);
        $calf = $this->cow($karim, 20, ['mother_details' => 'Old note about the mother', 'father_details' => 'AI bull']);

        // The editor shows what will be replaced before saving.
        $this->actingAs($karim)->get(route('cattle.family-tree', [$calf, 'edit' => 'parents']))->assertOk()
            ->assertSee('Saving a link replaces the external reference “Old note about the mother”.', false);

        // External -> linked (mother); father kept word for word.
        $this->putParents($karim, $calf, ['link', $moni->id], 'keep');
        $calf = $calf->fresh();
        $this->assertSame([$moni->id, null], [$calf->mother_id, $calf->mother_details]);
        $this->assertSame([null, 'AI bull'], [$calf->father_id, $calf->father_details]);

        // External -> linked (father), then linked -> external: the old father no longer lists the calf.
        $this->putParents($karim, $calf, 'keep', ['link', $sultan->id]);
        $this->assertSame([$calf->id], app(LineageService::class)->calvesOf($sultan)->pluck('id')->all());
        $this->putParents($karim, $calf->fresh(), 'keep', ['external', 'Demo semen batch S-018']);
        $calf = $calf->fresh();
        $this->assertSame([null, 'Demo semen batch S-018'], [$calf->father_id, $calf->father_details]);
        $this->assertSame([], app(LineageService::class)->calvesOf($sultan)->pluck('id')->all());

        // Clear the mother: both values go; no animal is deleted.
        $this->putParents($karim, $calf, 'clear', 'keep');
        $calf = $calf->fresh();
        $this->assertSame([null, null, 'Demo semen batch S-018'], [$calf->mother_id, $calf->mother_details, $calf->father_details]);
        $this->assertNotNull($moni->fresh());
        $this->assertSame(5, $calf->version);
    }

    public function test_a04_invalid_choices_change_nothing(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20);
        $cow = $this->cow($karim, 1650);
        $bull = $this->bull($karim, 4000);
        $unknownSex = $this->animal($karim, ['sex' => 'unknown', 'birth_date' => $this->day(-2000)]);

        $cases = [
            [['link', $calf->id], 'keep', 'mother', 'An animal cannot be its own parent.'],
            [['link', $bull->id], 'keep', 'mother', 'is not recorded as female'],
            ['keep', ['link', $cow->id], 'father', 'is not recorded as male'],
            [['link', $unknownSex->id], 'keep', 'mother', 'is not recorded as female'],
            [['external', '   '], 'keep', 'mother', 'Enter the mother’s details'],
            [['link', null], 'keep', 'mother', 'Choose the mother from your herd'],
            [['external', str_repeat('ষ', 301)], 'keep', 'mother', null],
        ];
        foreach ($cases as [$mother, $father, $slot, $message]) {
            $response = $this->putParents($karim, $calf, $mother, $father)->assertSessionHasErrors($slot);
            if ($message) {
                $this->assertStringContainsString($message, session('errors')->first($slot));
            }
        }

        // The same animal in both slots (a cow that is somehow both) and a link plus a different KB ID.
        $this->putParents($karim, $calf, ['link', $cow->id], ['external', 'x'])->assertSessionHasNoErrors();
        $calf = $calf->fresh();
        $this->assertSame(2, $calf->version);
        $this->actingAs($karim)->put(route('cattle.parents.update', $calf), [
            'version' => $calf->version, 'mother_action' => 'link', 'mother_id' => $cow->id, 'mother_kb_id' => $unknownSex->displayId(),
            'father_action' => 'keep',
        ])->assertSessionHasErrors('mother');
        $this->actingAs($karim)->put(route('cattle.parents.update', $calf), ['version' => $calf->version, 'mother_action' => 'adopt', 'father_action' => 'keep'])
            ->assertSessionHasErrors('mother_action');
        $this->assertSame(2, $calf->fresh()->version, 'no partial update or version step');

        // Exactly 300 Bangla characters is allowed.
        $this->putParents($karim, $calf, 'keep', ['external', str_repeat('ষ', 300)])->assertSessionHasNoErrors();
        $this->assertSame(300, mb_strlen($calf->fresh()->father_details));
    }

    public function test_a04_the_same_animal_cannot_be_both_parents(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20);
        $cow = $this->cow($karim, 1650);
        // Bad data: force the cow into the father slot directly, then try to also make it the mother.
        $calf->forceFill(['father_id' => $cow->id])->save();

        $this->putParents($karim, $calf->fresh(), ['link', $cow->id], 'keep')->assertSessionHasErrors('father');
        $this->assertNull($calf->fresh()->mother_id);
    }

    public function test_a05_exact_birth_dates_must_be_in_order_and_uncertain_ages_are_allowed_with_a_note(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 100);

        $this->putParents($karim, $calf, ['link', $this->cow($karim, 100)->id])->assertSessionHasErrors('mother'); // same day
        $this->putParents($karim, $calf, ['link', $this->cow($karim, 99)->id])->assertSessionHasErrors('mother');  // younger
        $this->assertSame(1, $calf->fresh()->version);

        $this->putParents($karim, $calf, ['link', $this->cow($karim, 101)->id])->assertSessionHasNoErrors()->assertSessionHas('lineage_notes', []);

        $estimated = Cattle::factory()->for($karim, 'farmer')->estimated(30)->create(['sex' => 'male']);
        $this->putParents($karim, $calf->fresh(), 'keep', ['link', $estimated->id])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('lineage_notes', fn ($notes) => str_contains($notes[0], 'age order could not be verified'));
        $unknown = Cattle::factory()->for($karim, 'farmer')->unknownAge()->create(['sex' => 'male']);
        $this->putParents($karim, $calf->fresh(), 'keep', ['link', $unknown->id])->assertSessionHasNoErrors();
        $this->assertSame($unknown->id, $calf->fresh()->father_id);
    }

    public function test_a06_archived_parents_stay_linked_and_an_archived_calf_is_read_only(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20);
        $oldCow = $this->cow($karim, 2600, ['nickname' => 'Bulbuli', 'archived_at' => now()]);

        $this->putParents($karim, $calf, ['link', $oldCow->id])->assertSessionHasNoErrors();
        $this->actingAs($karim)->get(route('cattle.family-tree', $calf))->assertSee('Bulbuli')->assertSee('Archived');

        $calf->fresh()->forceFill(['archived_at' => now()])->save();
        $this->actingAs($karim)->get(route('cattle.family-tree', $calf))->assertOk()
            ->assertSee('Restore the animal in its profile to change its parents.')
            ->assertDontSee('Save parents');
        $this->actingAs($karim)->get(route('cattle.family-tree', [$calf, 'edit' => 'parents']))->assertDontSee('Save parents');
        $this->putParents($karim, $calf, 'clear', 'keep')->assertSessionHasErrors('cattle');
        $this->assertSame($oldCow->id, $calf->fresh()->mother_id);
    }

    public function test_a12_identical_form_twice_and_stale_forms(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20);
        $cow = $this->cow($karim, 1650);
        $form = $this->parentForm($calf, ['link', $cow->id]);

        $this->actingAs($karim)->put(route('cattle.parents.update', $calf), $form)->assertRedirect();
        // The same old form again: version 1 is out of date now -> 409, nothing applied twice.
        $this->actingAs($karim)->put(route('cattle.parents.update', $calf), $form)->assertStatus(409);
        $this->assertSame(2, $calf->fresh()->version);

        // A current form that changes nothing: "No changes", version unchanged.
        $this->putParents($karim, $calf->fresh(), ['link', $cow->id], 'keep')->assertSessionHas('status', 'No changes: the parents were already recorded this way.');
        $this->assertSame(2, $calf->fresh()->version);

        // An F6 edit form opened before the F8 change gets 409 and does not touch the link.
        $staleEdit = ['operation' => 'save', 'version' => 1, 'nickname' => 'Renamed', 'sex' => 'female', 'breed_known' => 'no', 'age_update' => 'keep',
            'mother_details' => 'Typed in an old form'];
        $this->actingAs($karim)->patch(route('cattle.update', $calf), $staleEdit)->assertStatus(409);
        $this->assertSame($cow->id, $calf->fresh()->mother_id);

        // F6 first, then a stale F8 form.
        $f8Form = $this->parentForm($calf, 'clear');
        $this->actingAs($karim)->patch(route('cattle.update', $calf), ['version' => $calf->fresh()->version] + $staleEdit)->assertRedirect();
        $this->actingAs($karim)->put(route('cattle.parents.update', $calf), $f8Form)->assertStatus(409);
        $calf = $calf->fresh();
        $this->assertSame('Renamed', $calf->nickname);
        $this->assertSame($cow->id, $calf->mother_id, 'the F6 form never writes parent fields');
        $this->assertNull($calf->mother_details);
    }

    public function test_a15_a_failure_inside_the_save_rolls_back_both_slots(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20, ['father_details' => 'AI bull']);
        $cow = $this->cow($karim, 1650);

        Cattle::updating(function () {
            throw new RuntimeException('simulated database failure');
        });
        try {
            app(LineageService::class)->updateParents($karim, $calf, ['action' => 'link', 'cattle_id' => $cow->id], ['action' => 'clear'], 1);
            $this->fail('expected the simulated failure');
        } catch (RuntimeException $e) {
            $this->assertSame('simulated database failure', $e->getMessage());
        } finally {
            Cattle::flushEventListeners();
        }

        $calf = $calf->fresh();
        $this->assertSame([null, 'AI bull', 1], [$calf->mother_id, $calf->father_details, $calf->version]);
        $this->assertSame(1, $cow->fresh()->version);
        $this->assertSame(0, DB::transactionLevel() - 1, 'the save transaction was closed'); // RefreshDatabase keeps one open
    }

    public function test_the_service_refuses_a_stale_version_with_a_conflict(): void
    {
        $karim = $this->farmer();
        $calf = $this->cow($karim, 20);

        $this->expectException(CattleConflictException::class);
        app(LineageService::class)->updateParents($karim, $calf, ['action' => 'clear'], ['action' => 'keep'], 99);
    }
}
