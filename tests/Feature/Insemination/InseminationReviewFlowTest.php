<?php

namespace Tests\Feature\Insemination;

use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleAgentPermissionService;
use App\Services\InseminationReviewFlow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InseminationReviewFlowTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        Storage::fake('local');
        $cow = Cattle::factory()->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        app(CattleAgentPermissionService::class)->grant($cow->farmer, $cow, $agent);

        return [$cow, $agent, app('session.store'), app(InseminationReviewFlow::class), [
            'service_date' => now('Asia/Dhaka')->toDateString(),
            'sire_reference' => 'SEMEN-TEST-01',
            'cost' => '500.00',
            'notes' => 'Draft service notes',
            'submission_token' => (string) Str::uuid(),
        ]];
    }

    public function test_missing_review_returns_draft_and_no_record(): void
    {
        [$cow, $agent, $session, $flow, $draft] = $this->fixture();
        $result = $flow->submit($agent, $cow, $draft + ['acknowledged' => true, 'digest' => 'forged'], $session);
        $this->assertNull($result['record']);
        $this->assertNotNull($result['message']);
        $this->assertSame($draft, $result['draft']);
        $this->assertArrayNotHasKey('digest', $result['review']);
        $this->assertSame(0, InseminationRecord::count());
    }

    public function test_review_requires_acknowledgement_and_then_saves(): void
    {
        [$cow, $agent, $session, $flow, $draft] = $this->fixture();
        $first = $flow->review($agent, $cow, $draft, $session);
        $second = $flow->submit($agent, $cow, $draft + ['review_token' => $first['review']['token']], $session);
        $this->assertNull($second['record']);
        $this->assertNotSame($first['review']['token'], $second['review']['token']);
        $this->assertSame(0, InseminationRecord::count());
        $last = $flow->submit($agent, $cow, $draft + ['review_token' => $second['review']['token'], 'acknowledged' => true], $session);
        $this->assertNotNull($last['record']);
        $this->assertSame(1, InseminationRecord::count());
    }

    public function test_changed_reference_invalidates_review_and_retains_draft(): void
    {
        [$cow, $agent, $session, $flow, $draft] = $this->fixture();
        $first = $flow->review($agent, $cow, $draft, $session);
        $draft['sire_reference'] = 'SEMEN-TEST-02';
        $result = $flow->submit($agent, $cow, $draft + ['review_token' => $first['review']['token'], 'acknowledged' => true], $session);
        $this->assertNull($result['record']);
        $this->assertSame('SEMEN-TEST-02', $result['draft']['sire_reference']);
        $this->assertSame(0, InseminationRecord::count());
    }

    public function test_revocation_blocks_review_and_submission(): void
    {
        [$cow, $agent, $session, $flow, $draft] = $this->fixture();
        $review = $flow->review($agent, $cow, $draft, $session);
        app(CattleAgentPermissionService::class)->revoke($cow->farmer, $cow, $agent);
        $this->expectException(AuthorizationException::class);
        $flow->submit($agent, $cow, $draft + ['review_token' => $review['review']['token'], 'acknowledged' => true], $session);
    }

    public function test_correction_with_changed_reference_retains_original_until_reviewed(): void
    {
        [$cow, $agent, $session, $flow, $draft] = $this->fixture();
        $review = $flow->review($agent, $cow, $draft, $session);
        $record = $flow->submit($agent, $cow, $draft + ['review_token' => $review['review']['token'], 'acknowledged' => true], $session)['record'];
        $draft['sire_reference'] = 'SEMEN-TEST-03';
        $draft['version'] = $record->version;
        $draft['reason'] = 'Correct semen label';
        $result = $flow->submit($agent, $cow, $draft, $session, $record);
        $this->assertNull($result['record']);
        $this->assertSame('Correct semen label', $result['draft']['reason']);
        $this->assertSame('SEMEN-TEST-01', $record->fresh()->sire_reference);
        $this->assertSame(0, $record->revisions()->count());
        $saved = $flow->submit($agent, $cow, $draft + ['review_token' => $result['review']['token'], 'acknowledged' => true], $session, $record)['record'];
        $this->assertSame('SEMEN-TEST-03', $saved->sire_reference);
        $this->assertSame(1, $saved->revisions()->count());
    }
}
