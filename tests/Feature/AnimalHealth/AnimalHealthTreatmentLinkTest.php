<?php

namespace Tests\Feature\AnimalHealth;

use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\TreatmentRecord;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * F17 T6: start an F19 treatment record with the farmer's own words. F19 itself is not changed; these tests only use it.
 */
class AnimalHealthTreatmentLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function start(AnimalHealthRecord $record, ?User $as = null)
    {
        return $this->actingAs($as ?? $record->farmer)->post(route('guidance.animal-health.treatment', $record));
    }

    // ---- who may start a treatment record ----

    public function test_guests_non_farmers_and_other_farmers_cannot_use_the_route(): void
    {
        $record = AnimalHealthRecord::factory()->create(['animal_label' => 'Secret Lali']);

        $this->post(route('guidance.animal-health.treatment', $record))->assertRedirect(route('login'));
        $this->start($record, User::factory()->withRoles(Role::VETERINARIAN, Role::BUYER)->create())->assertForbidden();
        $this->start($record, User::factory()->withRoles(Role::FARMER)->create())->assertNotFound()->assertDontSee('Secret Lali');

        $this->assertSame(0, TreatmentRecord::count());
    }

    public function test_the_route_is_post_only_and_inside_the_csrf_protected_group(): void
    {
        $route = Route::getRoutes()->getByName('guidance.animal-health.treatment');
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('web', $route->gatherMiddleware());
        $this->assertContains('auth', $route->gatherMiddleware());

        $record = AnimalHealthRecord::factory()->create();
        $this->actingAs($record->farmer)->get(route('guidance.animal-health.index'))->assertOk();
        $this->assertContains(PreventRequestForgery::class, app('router')->getMiddlewareGroups()['web']);
        $this->actingAs($record->farmer)->get('/guidance/animal-health/'.$record->id.'/treatment')->assertStatus(405);
    }

    // ---- what is prefilled ----

    public function test_it_prefills_only_category_animal_name_and_the_original_description_and_saves_nothing(): void
    {
        $record = AnimalHealthRecord::factory()->completed(['summary' => 'AI-SUMMARY-TEXT', 'safe_care' => ['AI-CARE-ADVICE'], 'possible_causes' => [['name' => 'AI-CAUSE-NAME', 'matching_signs' => 'AI-SIGNS']]])
            ->create(['animal_label' => 'Lali', 'description' => 'Lali has been coughing & limping since Monday.']);

        $this->start($record)
            ->assertRedirect(route('treatments.create'))
            ->assertSessionHasInput('category', 'animal')
            ->assertSessionHasInput('subject_name', 'Lali')
            ->assertSessionHasInput('problem', 'Lali has been coughing & limping since Monday.')
            ->assertSessionMissing('_old_input.treatment_notes')
            ->assertSessionMissing('_old_input.treated_on')
            ->assertSessionMissing('_old_input.follow_up_date')
            ->assertSessionMissing('_old_input.status');
        $this->assertSame(['category', 'subject_name', 'problem'], array_keys(session('_old_input')));

        $form = $this->actingAs($record->farmer)->get(route('treatments.create'))->assertOk();
        $form->assertSee('value="Lali"', false)->assertSee('Lali has been coughing &amp; limping since Monday.', false);
        $this->assertMatchesRegularExpression('/<option value="animal"[^>]*selected/', $form->getContent());
        foreach (['AI-SUMMARY-TEXT', 'AI-CARE-ADVICE', 'AI-CAUSE-NAME', 'AI-SIGNS'] as $aiText) {
            $form->assertDontSee($aiText);
        }

        $this->assertSame(0, TreatmentRecord::count(), 'the farmer must review and submit the form; nothing is created here');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function speciesFallbacks(): array
    {
        return ['cow' => ['cow', 'Cow'], 'goat' => ['goat', 'Goat']];
    }

    #[DataProvider('speciesFallbacks')]
    public function test_without_an_animal_label_the_species_label_is_used(string $species, string $label): void
    {
        $record = AnimalHealthRecord::factory()->create(['species' => $species, 'animal_label' => null]);

        $this->start($record)->assertSessionHasInput('subject_name', $label);
    }

    public function test_the_draft_never_contains_ai_text_even_for_a_completed_check(): void
    {
        $record = AnimalHealthRecord::factory()->completed(['summary' => 'AI-SUMMARY-TEXT'])->create();

        $draft = $record->treatmentDraft();

        $this->assertSame(['category', 'subject_name', 'problem'], array_keys($draft));
        $this->assertStringNotContainsString('AI-SUMMARY-TEXT', json_encode($draft));
        $this->assertSame($record->description, $draft['problem']);
    }

    public function test_it_works_for_an_emergency_check_too_and_leaves_every_record_unchanged_with_no_ai_request(): void
    {
        $emergency = AnimalHealthRecord::factory()->skipped()->create(['animal_label' => null, 'species' => 'goat']);
        $completed = AnimalHealthRecord::factory()->for($emergency->farmer, 'farmer')->completed()->create();
        $before = [$emergency->fresh()->getAttributes(), $completed->fresh()->getAttributes()];

        $this->start($emergency)->assertRedirect(route('treatments.create'))->assertSessionHasInput('subject_name', 'Goat');
        $this->start($completed)->assertRedirect(route('treatments.create'));

        $this->assertSame($before, [$emergency->fresh()->getAttributes(), $completed->fresh()->getAttributes()]);
        $this->assertSame(0, TreatmentRecord::count());
        Http::assertNothingSent();
    }
}
