<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PregnancyCreateRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_owner_can_open_registration_form(): void
    {
        $cattle = Cattle::factory()->create();

        $this->actingAs($cattle->farmer)->get(route('cattle.pregnancies.create', $cattle))
            ->assertOk()
            ->assertViewIs('pregnancies.create')
            ->assertViewHas('inseminationOptions')
            ->assertSee('name="insemination_record_id"', false);
    }

    public function test_another_farmer_cannot_open_registration_form(): void
    {
        $cattle = Cattle::factory()->create();
        $other = Cattle::factory()->create()->farmer;

        $this->actingAs($other)->get(route('cattle.pregnancies.create', $cattle))
            ->assertNotFound();
    }

    public function test_archived_cattle_cannot_open_registration_form(): void
    {
        $cattle = Cattle::factory()->archived()->create();

        $this->actingAs($cattle->farmer)->get(route('cattle.pregnancies.create', $cattle))
            ->assertForbidden();
    }
}
