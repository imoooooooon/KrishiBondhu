<?php

namespace Tests\Feature\AnimalHealth;

use App\Http\Controllers\AnimalHealthController;
use App\Http\Controllers\PlannedController;
use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** F17 T2: animal health checks are private. Every request is sent directly, as an attacker would. */
class AnimalHealthAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); // nothing in T2 may call an outside service
    }

    private function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    public function test_the_routes_point_at_the_f17_controller_and_store_is_still_planned(): void
    {
        $this->assertSame(AnimalHealthController::class.'@index', Route::getRoutes()->getByName('guidance.animal-health.index')->getActionName());
        $this->assertSame(AnimalHealthController::class.'@create', Route::getRoutes()->getByName('guidance.animal-health.create')->getActionName());
        $this->assertSame(AnimalHealthController::class.'@show', Route::getRoutes()->getByName('guidance.animal-health.show')->getActionName());
        $this->assertSame(PlannedController::class.'@store', Route::getRoutes()->getByName('guidance.animal-health.store')->getActionName());
    }

    public function test_guests_are_sent_to_log_in_everywhere(): void
    {
        $record = AnimalHealthRecord::factory()->create();

        foreach ([
            $this->get(route('guidance.animal-health.index')),
            $this->get(route('guidance.animal-health.create')),
            $this->get(route('guidance.animal-health.show', $record)),
            $this->post(route('guidance.animal-health.store')),
        ] as $response) {
            $response->assertRedirect(route('login'));
        }
    }

    public function test_accounts_without_the_farmer_role_are_forbidden(): void
    {
        $vet = User::factory()->withRoles(Role::VETERINARIAN, Role::BUYER)->create();
        $record = AnimalHealthRecord::factory()->create(['animal_label' => 'Secret Lali']);

        $this->actingAs($vet)->get(route('guidance.animal-health.index'))->assertForbidden();
        $this->actingAs($vet)->get(route('guidance.animal-health.create'))->assertForbidden();
        $this->actingAs($vet)->post(route('guidance.animal-health.store'))->assertForbidden();
        $this->actingAs($vet)->get(route('guidance.animal-health.show', $record))->assertForbidden()->assertDontSee('Secret Lali');
    }

    public function test_another_farmer_gets_not_found_and_sees_nothing(): void
    {
        $record = AnimalHealthRecord::factory()->create(['animal_label' => 'Secret Lali', 'description' => 'Private note about my cow.']);

        $this->actingAs($this->farmer())->get(route('guidance.animal-health.show', $record))
            ->assertNotFound()
            ->assertDontSee('Secret Lali')
            ->assertDontSee('Private note about my cow.');
    }

    public function test_the_owner_sees_their_answers_and_status_but_no_photo_path_unknown_reason_code_or_raw_ai_output(): void
    {
        $farmer = $this->farmer();
        $record = AnimalHealthRecord::factory()->for($farmer, 'farmer')
            ->completed(['summary' => 'Unchecked AI text that is not shown on this page yet'])
            ->create([
                'species' => 'goat', 'animal_label' => 'Lali', 'age_group' => 'young', 'symptom_duration' => '4_7_days',
                'eating' => 'not_eating', 'drinking' => 'less', 'photo_path' => AnimalHealthRecord::PHOTO_DIRECTORY.'/abc-display.jpg',
                'symptoms' => ['diarrhoea', 'unknown_code'], 'urgency_reasons' => ['test_reason'],
            ]);

        $this->actingAs($farmer)->get(route('guidance.animal-health.show', $record))
            ->assertOk()
            ->assertSee('Animal health check: Lali')
            ->assertSee('Ready')
            ->assertSeeInOrder(['Goat', 'Lali', 'Young (calf or kid)', 'Loose or watery dung (diarrhoea)', '4 to 7 days', 'Not eating', 'Drinking less than usual'])
            ->assertSee('A photo was added. Only you can see it.')
            ->assertSee('not a confirmed diagnosis')
            ->assertSee('A veterinarian should examine this animal')
            ->assertSee('cannot tell that your animal is safe')
            ->assertSee(route('vets.index', ['animal' => 'goats']), false)
            ->assertDontSee($record->photo_path)
            ->assertDontSee('Unchecked AI text')
            ->assertDontSee('test_reason')     // only known reason codes are shown, as text
            ->assertDontSee('unknown_code');
    }

    public function test_farmer_html_in_their_own_answers_is_shown_as_text(): void
    {
        $farmer = $this->farmer();
        $record = AnimalHealthRecord::factory()->for($farmer, 'farmer')->create(['animal_label' => '<b>Lali</b>', 'description' => '<script>alert(1)</script>']);

        $this->actingAs($farmer)->get(route('guidance.animal-health.show', $record))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>Lali</b>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_history_shows_only_the_signed_in_farmers_checks(): void
    {
        $farmer = $this->farmer();
        $mine = AnimalHealthRecord::factory()->for($farmer, 'farmer')->completed()->create(['animal_label' => 'My cow Rani']);
        AnimalHealthRecord::factory()->for($farmer, 'farmer')->failed()->create(['species' => 'goat', 'animal_label' => null]);
        AnimalHealthRecord::factory()->create(['animal_label' => 'Neighbour bull']);

        $this->actingAs($farmer)->get(route('guidance.animal-health.index'))
            ->assertOk()
            ->assertSee('My cow Rani')
            ->assertSee('Ready')
            ->assertSee('Goat')   // no label: the species is shown
            ->assertSee('Failed')
            ->assertSee(route('guidance.animal-health.show', $mine))
            ->assertDontSee('Neighbour bull');
    }

    public function test_history_is_paginated_newest_first_with_a_stable_order(): void
    {
        $farmer = $this->farmer();
        foreach (range(1, 12) as $number) {
            AnimalHealthRecord::factory()->for($farmer, 'farmer')
                ->create(['animal_label' => "Animal number {$number}.", 'created_at' => now()->subDays(13 - $number)]);
        }
        // Same second as number 12: the newer id comes first.
        AnimalHealthRecord::factory()->for($farmer, 'farmer')->create(['animal_label' => 'Animal number 13.', 'created_at' => now()->subDay()]);

        $this->actingAs($farmer)->get(route('guidance.animal-health.index'))
            ->assertOk()
            ->assertSeeInOrder(['Animal number 13.', 'Animal number 12.', 'Animal number 11.', 'Animal number 4.'])
            ->assertDontSee('Animal number 3.')
            ->assertSee('Page 1 of 2');

        $this->actingAs($farmer)->get(route('guidance.animal-health.index', ['page' => 2]))
            ->assertOk()
            ->assertSeeInOrder(['Animal number 3.', 'Animal number 2.', 'Animal number 1.'])
            ->assertDontSee('Animal number 4.');
    }

    public function test_history_has_an_empty_state_for_a_new_farmer(): void
    {
        $this->actingAs($this->farmer())->get(route('guidance.animal-health.index'))
            ->assertOk()
            ->assertSee('You have not checked an animal yet')
            ->assertSee(route('guidance.animal-health.create'));
    }

    public function test_the_form_offers_cow_and_goat_every_sign_and_the_emergency_advice_before_submitting(): void
    {
        $page = $this->actingAs($this->farmer())->get(route('guidance.animal-health.create'))
            ->assertOk()
            ->assertSee('<option value="cow"', false)
            ->assertSee('<option value="goat"', false)
            ->assertSee('not a confirmed diagnosis')
            ->assertSee('Contact a veterinarian now, without waiting')
            ->assertSee('cannot stand up')
            ->assertSee('is bleeding heavily and the bleeding does not stop')
            ->assertSee('Stored here: your check and the optional photo are kept privately on this website')
            ->assertSee('Sent to Google Gemini')
            ->assertSee('We do not put your account name, phone number, email or the animal')
            ->assertSee('Please do not write names, phone numbers or addresses, and do not send photos that show people.')
            ->assertSee('type="submit"', false)
            ->assertDontSee('<fieldset disabled', false)
            ->assertDontSee('Not available yet');

        foreach (array_keys(AnimalHealthRecord::SYMPTOMS) as $code) {
            $page->assertSee('name="symptoms[]" value="'.$code.'"', false);
        }
        Http::assertNothingSent();
    }
}
