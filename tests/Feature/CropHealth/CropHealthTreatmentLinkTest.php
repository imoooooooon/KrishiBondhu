<?php

namespace Tests\Feature\CropHealth;

use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\TreatmentRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F16 T6: starting an F19 treatment record from a crop health check. F19 itself is unchanged. */
class CropHealthTreatmentLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_treatment_form_opens_with_only_the_farmers_own_words_filled_in(): void
    {
        $record = CropHealthRecord::factory()->completed()->create(['crop_name' => 'Tomato', 'description' => 'Brown spots on the lower leaves.']);
        $farmer = $record->farmer;

        $this->actingAs($farmer)->post(route('guidance.crop-health.treatment', $record))
            ->assertRedirect(route('treatments.create'));

        $this->assertSame(['category' => 'crop', 'subject_name' => 'Tomato', 'problem' => 'Brown spots on the lower leaves.'], session('_old_input'),
            'only these three values; no AI suggestion, notes, dates or status');

        // The real F19 form shows the values, and the farmer still has to write the actual treatment.
        $this->actingAs($farmer)->get(route('treatments.create'))
            ->assertOk()
            ->assertSee('<option value="crop" selected', false)
            ->assertSee('value="Tomato"', false)
            ->assertSee('Brown spots on the lower leaves.')
            ->assertDontSee('Early blight')
            ->assertSee('name="treatment_notes"', false);

        $this->assertSame(0, TreatmentRecord::count(), 'nothing is saved until the farmer presses Save');
    }

    public function test_the_longest_allowed_input_is_copied_without_being_cut(): void
    {
        $record = CropHealthRecord::factory()->completed()->create(['crop_name' => str_repeat('c', 100), 'description' => str_repeat('d', 2000)]);

        $this->assertSame([str_repeat('c', 100), str_repeat('d', 2000)], [$record->treatmentDraft()['subject_name'], $record->treatmentDraft()['problem']]);
    }

    public function test_it_is_a_post_only_action(): void
    {
        $record = CropHealthRecord::factory()->completed()->create();

        $this->actingAs($record->farmer)->get(route('guidance.crop-health.treatment', $record))->assertMethodNotAllowed();
    }

    public function test_only_the_owner_can_start_a_treatment_record_from_a_check(): void
    {
        $record = CropHealthRecord::factory()->completed()->create(['description' => 'Private field note.']);

        $this->post(route('guidance.crop-health.treatment', $record))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->withRoles(Role::BUYER)->create())->post(route('guidance.crop-health.treatment', $record))->assertForbidden();
        $this->actingAs(User::factory()->withRoles(Role::FARMER)->create())->post(route('guidance.crop-health.treatment', $record))
            ->assertNotFound()
            ->assertSessionMissing('_old_input');
    }

    public function test_the_result_page_offers_a_csrf_protected_form_only_for_ready_guidance(): void
    {
        $ready = CropHealthRecord::factory()->completed()->create();
        $failed = CropHealthRecord::factory()->failed()->create();

        $this->actingAs($ready->farmer)->get(route('guidance.crop-health.show', $ready))
            ->assertSee('Start a treatment record')
            ->assertSee('method="POST" action="'.route('guidance.crop-health.treatment', $ready).'"', false)
            ->assertSee('name="_token"', false);
        $this->actingAs($failed->farmer)->get(route('guidance.crop-health.show', $failed))
            ->assertDontSee('Start a treatment record');
    }
}
