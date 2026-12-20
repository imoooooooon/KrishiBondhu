<?php

namespace Tests\Feature\Insemination;

use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleAgentPermissionService;
use App\Services\InseminationRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgentHistoryRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_requires_an_authenticated_insemination_agent(): void
    {
        $this->get(route('agent.inseminations.index'))->assertRedirect(route('login'));
        $farmer = User::factory()->withRoles(Role::FARMER)->create();
        $this->actingAs($farmer)->get(route('agent.inseminations.index'))->assertForbidden();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $this->actingAs($agent)->get(route('agent.inseminations.index'))->assertOk()
            ->assertViewIs('insemination.agent-history')->assertSee(__('f7.no_records'));
        $this->get(route('agent.cattle.index'))->assertOk()->assertSee(route('agent.inseminations.index'));
    }

    public function test_history_shows_only_own_records_with_active_permissions(): void
    {
        Storage::fake('local');
        $cow = Cattle::factory()->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $other = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $permissions = app(CattleAgentPermissionService::class);
        $permissions->grant($cow->farmer, $cow, $agent);
        $permissions->grant($cow->farmer, $cow, $other);
        $this->recordService($cow, $agent, 'OWN-SIRE-TEST-01');
        $this->recordService($cow, $other, 'OTHER-SIRE-TEST-02');

        $this->actingAs($agent)->get(route('agent.inseminations.index'))->assertOk()
            ->assertSee('OWN-SIRE-TEST-01')->assertDontSee('OTHER-SIRE-TEST-02');

        $permissions->revoke($cow->farmer, $cow, $agent);
        $this->get(route('agent.inseminations.index'))->assertOk()
            ->assertDontSee('OWN-SIRE-TEST-01')->assertDontSee('OTHER-SIRE-TEST-02');
    }

    private function recordService(Cattle $cow, User $agent, string $sire): void
    {
        $service = app(InseminationRecordService::class);
        $session = app('session.store');
        $review = $service->preview($agent, $cow, $sire, $session);
        $service->create($agent, $cow, [
            'service_date' => now('Asia/Dhaka')->toDateString(),
            'sire_reference' => $sire,
            'cost' => '450.50',
            'notes' => 'Test service',
            'submission_token' => (string) Str::uuid(),
            'review_token' => $review['token'],
            'acknowledged' => true,
        ], $session);
    }
}
