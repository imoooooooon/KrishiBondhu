<?php

namespace Tests\Feature\Insemination;

use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InseminationAccessHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_owner_grants_and_revokes_access_to_one_cow_via_http(): void
    {
        $farmer = User::factory()->withRoles(Role::FARMER)->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $cow = Cattle::factory()->for($farmer, 'farmer')->create();
        $other = Cattle::factory()->for($farmer, 'farmer')->create();
        $history = route('cattle.inseminations.index', $cow);
        $this->actingAs($agent)->get($history)->assertNotFound();
        $this->actingAs($farmer)->post(route('cattle.agents.store', $cow), ['agent_phone' => $agent->phone])->assertRedirect($history);
        $this->get($history)->assertOk()->assertSee($agent->phone);
        $this->actingAs($agent)->get(route('agent.cattle.index'))->assertOk()->assertSee($cow->displayId())->assertDontSee($other->displayId());
        $this->get($history)->assertOk()->assertDontSee(__('f7.permissions'));
        $this->get(route('cattle.inseminations.index', $other))->assertNotFound();
        $this->get(route('cattle.show', $cow))->assertForbidden();
        $this->actingAs($farmer)->delete(route('cattle.agents.destroy', [$cow, $agent]))->assertRedirect($history);
        $this->actingAs($agent)->get($history)->assertNotFound();
        $this->get(route('agent.cattle.index'))->assertOk()->assertDontSee($cow->displayId());
    }

    public function test_unrelated_farmer_cannot_share_or_view_another_cow(): void
    {
        $cow = Cattle::factory()->create();
        $stranger = User::factory()->withRoles(Role::FARMER)->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $this->actingAs($stranger)->post(route('cattle.agents.store', $cow), ['agent_phone' => $agent->phone])->assertNotFound();
        $this->get(route('cattle.inseminations.index', $cow))->assertNotFound();
        $this->get(route('agent.cattle.index'))->assertForbidden();
        $this->assertDatabaseCount('cattle_agent_permissions', 0);
    }

    public function test_invalid_agent_is_rejected(): void
    {
        $cow = Cattle::factory()->create();
        $buyer = User::factory()->withRoles(Role::BUYER)->create();
        $this->actingAs($cow->farmer)->from(route('cattle.inseminations.index', $cow))
            ->post(route('cattle.agents.store', $cow), ['agent_phone' => $buyer->phone])
            ->assertSessionHasErrors('agent_phone');
        $this->assertDatabaseCount('cattle_agent_permissions', 0);
    }
}
