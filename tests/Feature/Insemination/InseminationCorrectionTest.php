<?php

namespace Tests\Feature\Insemination;

use App\Exceptions\BreedingCheckException;
use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleAgentPermissionService;
use App\Services\InseminationCorrectionService;
use App\Services\InseminationRecordService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InseminationCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private function original(): array
    {
        Storage::fake('local');
        $cow = Cattle::factory()->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        app(CattleAgentPermissionService::class)->grant($cow->farmer, $cow, $agent);
        $session = app('session.store');
        $service = app(InseminationRecordService::class);
        $review = $service->preview($agent, $cow, 'SEMEN-01', $session);
        $record = $service->create($agent, $cow, [
            'service_date' => now('Asia/Dhaka')->toDateString(),
            'sire_reference' => 'SEMEN-01',
            'cost' => '400.00',
            'submission_token' => (string) Str::uuid(),
            'review_token' => $review['token'],
            'acknowledged' => true,
        ], $session);

        return [$agent, $record, $session];
    }

    private function changes(InseminationRecord $record, array $overrides = []): array
    {
        return array_replace([
            'version' => $record->version,
            'service_date' => $record->service_date->toDateString(),
            'sire_reference' => $record->sire_reference,
            'cost' => '450.00',
            'notes' => 'Corrected receipt',
            'reason' => 'Receipt amount was entered incorrectly',
        ], $overrides);
    }

    public function test_correction_retains_original_and_preserves_f9_summary(): void
    {
        [$agent, $record, $session] = $this->original();
        $corrected = app(InseminationCorrectionService::class)->correct($agent, $record, $this->changes($record), $session);
        $revision = $corrected->revisions()->sole();
        $this->assertSame(2, $corrected->version);
        $this->assertSame('450.00', $corrected->cost);
        $this->assertSame(1, $revision->version);
        $this->assertSame('400.00', $revision->snapshot['cost']);
        $this->assertSame($agent->id, $revision->corrected_by);
        $this->assertSame($record->breeding_check, $revision->snapshot['breeding_check']);
        $this->assertSame($record->breeding_check, $corrected->breeding_check);
    }

    public function test_stale_version_cannot_overwrite_a_correction(): void
    {
        [$agent, $record, $session] = $this->original();
        $service = app(InseminationCorrectionService::class);
        $input = $this->changes($record);
        $service->correct($agent, $record, $input, $session);
        try {
            $service->correct($agent, $record, $input, $session);
            $this->fail('Stale correction accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('version', $e->errors());
        }
        $this->assertSame(1, $record->revisions()->count());
        $this->assertSame(2, $record->fresh()->version);
    }

    public function test_changed_sire_requires_new_review_and_acknowledgement(): void
    {
        [$agent, $record, $session] = $this->original();
        $service = app(InseminationCorrectionService::class);
        $input = $this->changes($record, ['sire_reference' => 'SEMEN-02']);
        try {
            $service->correct($agent, $record, $input, $session);
            $this->fail('Unreviewed sire accepted');
        } catch (BreedingCheckException) {
            $this->assertSame(0, $record->revisions()->count());
        }
        $review = app(InseminationRecordService::class)->preview($agent, $record->cattle, 'SEMEN-02', $session);
        $input['review_token'] = $review['token'];
        try {
            $service->correct($agent, $record, $input, $session);
            $this->fail('Unacknowledged sire accepted');
        } catch (BreedingCheckException) {
            $this->assertSame(0, $record->revisions()->count());
        }
        $input['acknowledged'] = true;
        $corrected = $service->correct($agent, $record, $input, $session);
        $this->assertSame('SEMEN-02', $corrected->sire_reference);
        $this->assertSame('SEMEN-01', $corrected->revisions()->sole()->snapshot['sire_reference']);
        $this->assertNotSame($record->breeding_check['digest'], $corrected->breeding_check['digest']);
    }

    public function test_revoked_agent_cannot_correct(): void
    {
        [$agent, $record, $session] = $this->original();
        $cow = $record->cattle;
        app(CattleAgentPermissionService::class)->revoke($cow->farmer, $cow, $agent);
        $this->expectException(AuthorizationException::class);
        app(InseminationCorrectionService::class)->correct($agent, $record, $this->changes($record), $session);
    }

    public function test_another_shared_agent_cannot_correct_the_original_agents_record(): void
    {
        [, $record, $session] = $this->original();
        $other = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $cow = $record->cattle;
        app(CattleAgentPermissionService::class)->grant($cow->farmer, $cow, $other);
        try {
            app(InseminationCorrectionService::class)->correct($other, $record, $this->changes($record), $session);
            $this->fail('Another agent corrected the record');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertSame(0, $record->revisions()->count());
    }

    public function test_correction_requires_reason(): void
    {
        [$agent, $record, $session] = $this->original();
        $this->expectException(ValidationException::class);
        app(InseminationCorrectionService::class)->correct($agent, $record, $this->changes($record, ['reason' => '']), $session);
    }
}
