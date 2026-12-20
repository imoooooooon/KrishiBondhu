<?php

namespace Tests\Feature\Insemination;

use App\Exceptions\BreedingCheckException;
use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleAgentPermissionService;
use App\Services\InseminationRecordService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InseminationCreationTest extends TestCase
{
    use RefreshDatabase;

    private function setupPair(): array
    {
        Storage::fake('local');
        $cow = Cattle::factory()->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        app(CattleAgentPermissionService::class)->grant($cow->farmer, $cow, $agent);

        return [$cow, $agent];
    }

    private function input(array $overrides = []): array
    {
        return array_replace([
            'service_date' => now('Asia/Dhaka')->toDateString(),
            'sire_reference' => 'DEMO-SEMEN-01',
            'cost' => '450.50',
            'notes' => 'Test service',
            'submission_token' => (string) Str::uuid(),
            'acknowledged' => true,
        ], $overrides);
    }

    public function test_reviewed_service_is_saved_once_with_server_owned_identity(): void
    {
        [$cow, $agent] = $this->setupPair();
        $service = app(InseminationRecordService::class);
        $session = app('session.store');
        $review = $service->preview($agent, $cow, 'DEMO-SEMEN-01', $session);
        $input = $this->input(['review_token' => $review['token'], 'agent_id' => $cow->farmer_id, 'breeding_check' => []]);
        $record = $service->create($agent, $cow, $input, $session);
        $this->assertSame($agent->id, $record->agent_id);
        $this->assertSame('450.50', $record->cost);
        $this->assertTrue($record->breeding_check['sire_incomplete']);
        $this->assertSame($agent->id, $record->breeding_check['acknowledged_by']);
        $this->assertSame($record->id, $service->create($agent, $cow, $input, $session)->id);
        $this->assertSame(1, InseminationRecord::count());
    }

    public function test_no_review_means_no_record(): void
    {
        [$cow, $agent] = $this->setupPair();
        $this->expectException(BreedingCheckException::class);
        app(InseminationRecordService::class)->create($agent, $cow, $this->input(), app('session.store'));
    }

    public function test_external_sire_warning_requires_acknowledgement(): void
    {
        [$cow, $agent] = $this->setupPair();
        $service = app(InseminationRecordService::class);
        $session = app('session.store');
        $review = $service->preview($agent, $cow, 'DEMO-SEMEN-01', $session);
        $this->expectException(BreedingCheckException::class);
        $service->create($agent, $cow, $this->input(['review_token' => $review['token'], 'acknowledged' => false]), $session);
    }

    public function test_revoked_agent_cannot_use_an_old_review(): void
    {
        [$cow, $agent] = $this->setupPair();
        $service = app(InseminationRecordService::class);
        $session = app('session.store');
        $review = $service->preview($agent, $cow, 'DEMO-SEMEN-01', $session);
        app(CattleAgentPermissionService::class)->revoke($cow->farmer, $cow, $agent);
        $this->expectException(AuthorizationException::class);
        $service->create($agent, $cow, $this->input(['review_token' => $review['token']]), $session);
    }

    public function test_invalid_cost_is_rejected(): void
    {
        [$cow, $agent] = $this->setupPair();
        $this->expectException(ValidationException::class);
        app(InseminationRecordService::class)->create($agent, $cow, $this->input(['cost' => '-1']), app('session.store'));
    }
}
