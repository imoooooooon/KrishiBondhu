<?php

namespace Tests\Feature\CropHealth;

use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F16 T2: crop health checks are private. Every request is sent directly, as an attacker would. */
class CropHealthAccessTest extends TestCase
{
    use RefreshDatabase;

    private function farmer(): User
    {
        return User::factory()->withRoles(Role::FARMER)->create();
    }

    public function test_guests_are_sent_to_log_in_everywhere(): void
    {
        $record = CropHealthRecord::factory()->create();

        foreach ([
            $this->get(route('guidance.crop-health.index')),
            $this->get(route('guidance.crop-health.create')),
            $this->get(route('guidance.crop-health.show', $record)),
            $this->post(route('guidance.crop-health.store')),
        ] as $response) {
            $response->assertRedirect(route('login'));
        }
    }

    public function test_accounts_without_the_farmer_role_are_forbidden(): void
    {
        $buyer = User::factory()->withRoles(Role::BUYER, Role::SELLER)->create();
        $record = CropHealthRecord::factory()->create(['crop_name' => 'Secret tomato']);

        $this->actingAs($buyer)->get(route('guidance.crop-health.index'))->assertForbidden();
        $this->actingAs($buyer)->get(route('guidance.crop-health.create'))->assertForbidden();
        $this->actingAs($buyer)->post(route('guidance.crop-health.store'))->assertForbidden();
        $this->actingAs($buyer)->get(route('guidance.crop-health.show', $record))->assertForbidden()->assertDontSee('Secret tomato');
    }

    public function test_another_farmer_gets_not_found_and_sees_nothing(): void
    {
        $record = CropHealthRecord::factory()->create(['crop_name' => 'Secret tomato', 'description' => 'Private note about my field.']);

        $this->actingAs($this->farmer())->get(route('guidance.crop-health.show', $record))
            ->assertNotFound()
            ->assertDontSee('Secret tomato')
            ->assertDontSee('Private note about my field.');
    }

    public function test_the_owner_sees_status_and_own_input_but_no_photo_path_or_ai_output(): void
    {
        $farmer = $this->farmer();
        $record = CropHealthRecord::factory()->for($farmer, 'farmer')
            ->completed(['possible_problems' => ['Unchecked AI text that must not be shown yet']])
            ->create(['crop_name' => 'Brinjal', 'crop_stage' => 'flowering', 'affected_part' => 'fruit_or_grain', 'spread' => 'most_of_field']);

        $this->actingAs($farmer)->get(route('guidance.crop-health.show', $record))
            ->assertOk()
            ->assertSee('Brinjal')
            ->assertSee('Ready')
            ->assertSeeInOrder(['Flowering', 'Fruit or grain', 'Most of the field', 'Brown spots with yellow edges'])
            ->assertSee('not a confirmed diagnosis')
            ->assertDontSee($record->photo_path)
            ->assertDontSee(CropHealthRecord::PHOTO_DIRECTORY)
            ->assertDontSee('Unchecked AI text');
    }

    public function test_farmer_html_in_their_own_input_is_shown_as_text(): void
    {
        $farmer = $this->farmer();
        $record = CropHealthRecord::factory()->for($farmer, 'farmer')->create(['description' => '<script>alert(1)</script>']);

        $this->actingAs($farmer)->get(route('guidance.crop-health.show', $record))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_history_shows_only_the_signed_in_farmers_checks(): void
    {
        $farmer = $this->farmer();
        $mine = CropHealthRecord::factory()->for($farmer, 'farmer')->completed()->create(['crop_name' => 'My potato field']);
        CropHealthRecord::factory()->for($farmer, 'farmer')->failed()->create(['crop_name' => 'My jute field']);
        CropHealthRecord::factory()->create(['crop_name' => 'Neighbour mustard']);

        $this->actingAs($farmer)->get(route('guidance.crop-health.index'))
            ->assertOk()
            ->assertSee('My potato field')
            ->assertSee('Ready')
            ->assertSee('My jute field')
            ->assertSee('Failed')
            ->assertSee(route('guidance.crop-health.show', $mine))
            ->assertDontSee('Neighbour mustard');
    }

    public function test_history_is_paginated_newest_first(): void
    {
        $farmer = $this->farmer();
        foreach (range(1, 12) as $number) {
            CropHealthRecord::factory()->for($farmer, 'farmer')
                ->create(['crop_name' => "Crop number {$number}.", 'created_at' => now()->subDays(13 - $number)]);
        }

        $this->actingAs($farmer)->get(route('guidance.crop-health.index'))
            ->assertOk()
            ->assertSeeInOrder(['Crop number 12.', 'Crop number 11.', 'Crop number 3.'])
            ->assertDontSee('Crop number 2.')
            ->assertSee('Page 1 of 2');

        $this->actingAs($farmer)->get(route('guidance.crop-health.index', ['page' => 2]))
            ->assertOk()
            ->assertSeeInOrder(['Crop number 2.', 'Crop number 1.'])
            ->assertDontSee('Crop number 3.');
    }

    public function test_history_has_an_empty_state_for_a_new_farmer(): void
    {
        $this->actingAs($this->farmer())->get(route('guidance.crop-health.index'))
            ->assertOk()
            ->assertSee('You have not checked a crop problem yet')
            ->assertSee(route('guidance.crop-health.create'));
    }

    public function test_the_form_cannot_be_sent_yet_and_a_direct_post_creates_nothing(): void
    {
        $farmer = $this->farmer();

        $this->actingAs($farmer)->get(route('guidance.crop-health.create'))
            ->assertOk()
            ->assertSee('Not available yet')
            ->assertSee('<fieldset disabled', false)
            ->assertDontSee('type="submit"', false);

        $this->actingAs($farmer)->post(route('guidance.crop-health.store'), ['crop_name' => 'Rice'])
            ->assertStatus(501);
        $this->assertSame(0, CropHealthRecord::count());
    }

    public function test_animal_health_routes_are_still_planned(): void
    {
        $this->actingAs($this->farmer())->get(route('guidance.animal-health.index'))->assertOk()->assertSee('guidance.animal-health.index');
    }
}
