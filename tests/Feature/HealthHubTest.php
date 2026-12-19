<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_the_hub_with_links_to_the_built_health_pages(): void
    {
        $this->get(route('health.index'))
            ->assertOk()
            ->assertDontSee('Planned page')
            ->assertSee(route('guidance.soil.create'), false)
            ->assertSee(route('vets.index'), false)
            ->assertSee(route('treatments.index'), false);
    }

    public function test_crop_and_animal_health_areas_link_to_their_feature_pages(): void
    {
        $this->get(route('health.index'))
            ->assertOk()
            ->assertSee('Crop disease identification')
            ->assertSee('Animal health guidance')
            ->assertSee(route('guidance.crop-health.create'), false)
            ->assertSee(route('guidance.animal-health.create'), false)
            ->assertDontSee('Coming soon');
    }

    public function test_hub_renders_in_bangla_with_crop_and_animal_health_links(): void
    {
        Role::firstOrCreate(['slug' => Role::FARMER], ['name' => 'Farmer']);

        $farmer = User::factory()
            ->withRoles(Role::FARMER)
            ->create(['locale' => 'bn']);

        $this->actingAs($farmer)
            ->get(route('health.index'))
            ->assertOk()
            ->assertSee('ফসল ও পশুর স্বাস্থ্য')
            ->assertSee('ফসলের রোগ শনাক্তকরণ')
            ->assertSee('পশুর স্বাস্থ্য বিষয়ে পরামর্শ')
            ->assertSee(route('guidance.crop-health.create'), false)
            ->assertSee(route('guidance.animal-health.create'), false)
            ->assertDontSee('শীঘ্রই আসছে')
            ->assertDontSee('Coming soon');
    }
}
