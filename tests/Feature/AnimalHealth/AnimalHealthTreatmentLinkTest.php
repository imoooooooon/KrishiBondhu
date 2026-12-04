<?php

namespace Tests\Feature\AnimalHealth;

use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\TreatmentRecord;
use App\Models\User;
use App\Models\VeterinarianProfile;
use App\Models\VisitRequest;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * F17 T6: links to F18 (find a vet, filtered by species) and F19 (start a treatment record with the farmer's own words).
 * F18 and F19 themselves are not changed; these tests only use them.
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

    private function listedVet(string $name, array $treats): void
    {
        $user = User::factory()->withRoles(Role::VETERINARIAN)->create(['name' => $name]);
        $profile = new VeterinarianProfile(['district' => 'Rajshahi', 'upazila' => 'Paba', 'address' => 'Station Road', 'is_listed' => true] + $treats);
        $profile->user_id = $user->id;
        $profile->save();
    }

    // ---- F18: the existing species-filtered referral ----

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function speciesAndUrgency(): array
    {
        return [
            'cow, vet needed' => ['cow', 'cattle', false],
            'goat, vet needed' => ['goat', 'goats', false],
            'cow, emergency' => ['cow', 'cattle', true],
            'goat, emergency' => ['goat', 'goats', true],
        ];
    }

    #[DataProvider('speciesAndUrgency')]
    public function test_the_vet_link_is_filtered_to_the_species_and_never_books_a_visit(string $species, string $filter, bool $emergency): void
    {
        $record = $emergency
            ? AnimalHealthRecord::factory()->skipped()->create(['species' => $species])
            : AnimalHealthRecord::factory()->completed()->create(['species' => $species]);
        $url = route('vets.index', ['animal' => $filter]);

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertOk()
            ->assertSee('href="'.$url.'"', false)
            ->assertDontSee(route('visit-requests.index'), false);

        $this->assertSame(0, VisitRequest::count());
        Http::assertNothingSent();
    }

    public function test_the_filtered_vet_directory_lists_only_vets_for_that_species(): void
    {
        $this->listedVet('Dr Cattle Only', ['treats_cattle' => true]);
        $this->listedVet('Dr Goats Only', ['treats_goats' => true]);
        $farmer = User::factory()->withRoles(Role::FARMER)->create();

        $this->actingAs($farmer)->get(route('vets.index', ['animal' => 'cattle']))->assertSee('Dr Cattle Only')->assertDontSee('Dr Goats Only');
        $this->actingAs($farmer)->get(route('vets.index', ['animal' => 'goats']))->assertSee('Dr Goats Only')->assertDontSee('Dr Cattle Only');
    }

    public function test_in_an_emergency_the_vet_button_comes_first_and_is_the_primary_action(): void
    {
        $record = AnimalHealthRecord::factory()->skipped()->create(['species' => 'cow']);
        $page = $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))->assertOk();

        $page->assertSeeInOrder(['Contact a veterinarian now', 'Find a veterinarian', 'Keep a treatment record']);
        // Not the secondary style the "vet needed" panel uses.
        $this->assertMatchesRegularExpression('/<a [^>]*href="'.preg_quote(route('vets.index', ['animal' => 'cattle']), '/').'"[^>]*class="[^"]*btn--primary/', $page->getContent());
    }

    public function test_the_treatment_card_says_it_is_only_a_record_and_does_not_treat_or_book(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('does not book a veterinarian and does not treat your animal')
            ->assertSee('Nothing is saved until you write the treatment and press Save.')
            ->assertSee('Start a treatment record');
    }

    public function test_the_treatment_card_is_a_secondary_action_after_the_guidance_or_the_retry_controls(): void
    {
        $completed = AnimalHealthRecord::factory()->completed(['summary' => 'AI-SUMMARY-TEXT'])->create();
        $failed = AnimalHealthRecord::factory()->failed()->create();
        $emergency = AnimalHealthRecord::factory()->skipped()->create();

        $page = $this->actingAs($completed->farmer)->get(route('guidance.animal-health.show', $completed))
            ->assertSeeInOrder(['A veterinarian should examine this animal', 'AI-written guidance', 'What this guidance cannot tell you', 'Keep a treatment record'])->getContent();
        preg_match('~<form[^>]*'.preg_quote(route('guidance.animal-health.treatment', $completed), '~').'[^>]*>.*?</form>~s', $page, $form);
        $this->assertStringContainsString('btn--secondary', $form[0] ?? '');
        $this->assertStringNotContainsString('btn--primary', $form[0] ?? '');

        $this->actingAs($failed->farmer)->get(route('guidance.animal-health.show', $failed))->assertSeeInOrder(['Guidance could not be generated', 'Try again', 'Keep a treatment record']);
        $this->actingAs($emergency->farmer)->get(route('guidance.animal-health.show', $emergency))->assertSeeInOrder(['Find a veterinarian', 'Keep a treatment record']);
    }

    public function test_the_temporary_emergency_warning_hides_the_treatment_card_with_the_older_guidance(): void
    {
        $record = AnimalHealthRecord::factory()->completed(['summary' => 'AI-SUMMARY-TEXT'])->create(['species' => 'cow']);

        $this->withSession(['emergency_notice' => ['record_id' => $record->id, 'reasons' => ['cannot_stand'], 'species' => 'cow']])
            ->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('Contact a veterinarian now')
            ->assertSee(route('vets.index', ['animal' => 'cattle']), false)
            ->assertDontSee('AI-SUMMARY-TEXT')
            ->assertDontSee('Keep a treatment record')
            ->assertDontSee(route('guidance.animal-health.treatment', $record), false);

        $this->flushSession();
        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))->assertSee('Keep a treatment record');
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

    public function test_the_page_form_posts_with_a_csrf_token(): void
    {
        $record = AnimalHealthRecord::factory()->completed()->create();

        $this->actingAs($record->farmer)->get(route('guidance.animal-health.show', $record))
            ->assertSee('method="POST" action="'.route('guidance.animal-health.treatment', $record).'"', false)
            ->assertSee('name="_token"', false);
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
