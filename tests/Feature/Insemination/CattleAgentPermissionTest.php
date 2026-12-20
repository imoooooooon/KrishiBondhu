<?php

namespace Tests\Feature\Insemination;

use App\Models\Cattle;
use App\Models\CattleAgentPermission;
use App\Models\Role;
use App\Models\User;
use App\Policies\CattleAgentPermissionPolicy;
use App\Services\CattleAgentPermissionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CattleAgentPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_permission_is_specific_to_one_cow_and_revocation_removes_access(): void
    {
        $farmer = User::factory()->withRoles(Role::FARMER)->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $cow = Cattle::factory()->for($farmer, 'farmer')->create();
        $other = Cattle::factory()->for($farmer, 'farmer')->create();
        $service = app(CattleAgentPermissionService::class);
        $policy = app(CattleAgentPermissionPolicy::class);
        $this->assertTrue($policy->viewRecords($farmer, $cow)->allowed());
        $this->assertTrue($policy->recordService($agent, $cow)->denied());
        $permission = $service->grant($farmer, $cow, $agent);
        $this->assertTrue($policy->recordService($agent, $cow)->allowed());
        $this->assertTrue($policy->viewRecords($agent, $other)->denied());
        $this->assertSame($permission->id, $service->grant($farmer, $cow, $agent)->id);
        $service->revoke($farmer, $cow, $agent);
        $service->revoke($farmer, $cow, $agent);
        $this->assertTrue($policy->viewRecords($agent, $cow)->denied());
        $this->assertNotNull($permission->fresh()->revoked_at);
        $this->assertSame($permission->id, $service->grant($farmer, $cow, $agent)->id);
        $this->assertSame(1, CattleAgentPermission::count());
        $this->assertTrue($policy->recordService($agent, $cow)->allowed());
    }

    public function test_another_farmer_cannot_share_a_private_cow(): void
    {
        $cow = Cattle::factory()->create();
        $stranger = User::factory()->withRoles(Role::FARMER)->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $this->expectException(AuthorizationException::class);
        app(CattleAgentPermissionService::class)->grant($stranger, $cow, $agent);
    }

    public function test_a_non_agent_cannot_be_granted_access(): void
    {
        $cow = Cattle::factory()->create();
        $buyer = User::factory()->withRoles(Role::BUYER)->create();
        $this->expectException(ValidationException::class);
        app(CattleAgentPermissionService::class)->grant($cow->farmer, $cow, $buyer);
    }

    public function test_archived_cow_preserves_read_access_but_disallows_recording(): void
    {
        $cow = Cattle::factory()->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        app(CattleAgentPermissionService::class)->grant($cow->farmer, $cow, $agent);
        $cow->forceFill(['archived_at' => now()])->save();
        $policy = app(CattleAgentPermissionPolicy::class);
        $this->assertTrue($policy->viewRecords($agent, $cow)->allowed());
        $this->assertTrue($policy->recordService($agent, $cow)->denied());
    }
}
