<?php

namespace Tests\Feature\CropHealth;

use App\Exceptions\AiGuidanceException;
use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F16 T1: the request lifecycle rules on CropHealthRecord (claiming, finishing, retries, duplicates). */
class CropHealthRecordLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The database keeps whole seconds only; a test that crossed into the next second would see 29 s instead of 30 s.
        $this->freezeSecond();
    }

    public function test_the_same_submission_token_is_saved_only_once_per_farmer(): void
    {
        $first = CropHealthRecord::factory()->create();

        // Another farmer may (by chance) use the same token: the rule is per farmer.
        CropHealthRecord::factory()->create(['submission_token' => $first->submission_token]);

        $this->expectException(UniqueConstraintViolationException::class);
        CropHealthRecord::factory()->for($first->farmer, 'farmer')->create(['submission_token' => $first->submission_token]);
    }

    public function test_the_owner_relation_and_protected_fields(): void
    {
        $farmer = User::factory()->withRoles(Role::FARMER)->create();
        $record = CropHealthRecord::factory()->for($farmer, 'farmer')->create();

        $this->assertTrue($record->farmer->is($farmer));

        // A form can never set the owner, status or answer through mass assignment.
        $filled = new CropHealthRecord(['farmer_id' => 999, 'status' => 'completed', 'guidance' => ['x'], 'crop_name' => 'Rice']);
        $this->assertEquals(['crop_name' => 'Rice', 'status' => 'pending', 'attempt_count' => 0], $filled->getAttributes());
    }

    public function test_a_pending_request_is_claimed_once_and_a_second_claim_is_refused(): void
    {
        $record = CropHealthRecord::factory()->create();
        $sameRowInAnotherRequest = CropHealthRecord::find($record->id);

        $this->assertSame(1, $record->claimAttempt());
        $this->assertSame([CropHealthRecord::STATUS_PROCESSING, 1], [$record->status, $record->attempt_count]);

        $this->assertNull($sameRowInAnotherRequest->claimAttempt(), 'an attempt is already running');
        $this->assertSame(1, $record->fresh()->attempt_count);
    }

    public function test_completed_requests_and_requests_out_of_attempts_cannot_be_claimed(): void
    {
        $completed = CropHealthRecord::factory()->completed()->create();
        $usedUp = CropHealthRecord::factory()->failed(attempts: CropHealthRecord::MAX_ATTEMPTS)->create();

        $this->assertNull($completed->claimAttempt());
        $this->assertFalse($completed->canRetry());
        $this->assertNull($usedUp->claimAttempt());
        $this->assertFalse($usedUp->canRetry());
        $this->assertSame(CropHealthRecord::MAX_ATTEMPTS, $usedUp->fresh()->attempt_count);
    }

    public function test_a_failed_request_with_attempts_left_can_be_claimed_again_after_the_cooldown(): void
    {
        $record = CropHealthRecord::factory()->failed(AiGuidanceException::RATE_LIMITED, attempts: 2)->create();

        $this->assertTrue($record->canRetry());
        $this->assertSame(3, $record->claimAttempt());
        $this->assertSame([CropHealthRecord::STATUS_PROCESSING, 3, null], [$record->status, $record->attempt_count, $record->error_code]);
    }

    public function test_a_direct_claim_cannot_skip_the_retry_cooldown(): void
    {
        $record = CropHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]);

        // Eligible in principle (the button is shown with a wait), but the database claim refuses it for now.
        $this->assertTrue($record->canRetry());
        $this->assertGreaterThan(0, $record->retryWaitSeconds());
        $this->assertNull($record->claimAttempt());
        $this->assertSame([CropHealthRecord::STATUS_FAILED, 1], [$record->status, $record->attempt_count]);

        $this->travel(CropHealthRecord::RETRY_COOLDOWN_SECONDS - 1)->seconds();
        $this->assertNull($record->claimAttempt(), 'one second early');

        $this->travel(1)->seconds();
        $this->assertSame(0, $record->retryWaitSeconds());
        $this->assertSame(2, $record->claimAttempt());
    }

    public function test_a_stuck_request_can_be_reclaimed_and_the_late_old_attempt_cannot_overwrite_the_new_one(): void
    {
        $record = CropHealthRecord::factory()->create();
        $oldAttempt = CropHealthRecord::find($record->id);
        $oldNumber = $oldAttempt->claimAttempt(); // attempt 1 starts, then hangs
        $this->assertSame(1, $oldNumber);

        $this->travel(CropHealthRecord::STALE_AFTER_SECONDS - 1)->seconds();
        $this->assertNull(CropHealthRecord::find($record->id)->claimAttempt(), 'not stale yet');

        $this->travel(2)->seconds();
        $newAttempt = CropHealthRecord::find($record->id);
        $this->assertTrue($newAttempt->isStuck());
        $newNumber = $newAttempt->claimAttempt();
        $this->assertSame(2, $newNumber);

        $this->assertTrue($newAttempt->finishAttempt($newNumber, ['status' => CropHealthRecord::STATUS_COMPLETED, 'guidance' => json_encode(['new'])]));

        // The old object is refreshed (it now holds attempt_count = 2), but it still finishes with ITS number, 1.
        $oldAttempt->refresh();
        $this->assertSame(2, $oldAttempt->attempt_count);
        $this->assertFalse($oldAttempt->finishAttempt($oldNumber, ['status' => CropHealthRecord::STATUS_FAILED, 'error_code' => AiGuidanceException::TIMEOUT]));
        $this->assertSame([CropHealthRecord::STATUS_COMPLETED, ['new'], null], [$oldAttempt->status, $oldAttempt->guidance, $oldAttempt->error_code]);
    }

    public function test_an_old_attempt_cannot_overwrite_a_newer_running_attempt(): void
    {
        $record = CropHealthRecord::factory()->create();
        $oldNumber = $record->claimAttempt();
        $this->travel(CropHealthRecord::STALE_AFTER_SECONDS + 1)->seconds();
        $newNumber = CropHealthRecord::find($record->id)->claimAttempt(); // attempt 2 is still running

        $this->assertFalse($record->fresh()->finishAttempt($oldNumber, ['status' => CropHealthRecord::STATUS_COMPLETED]));
        $this->assertSame([CropHealthRecord::STATUS_PROCESSING, $newNumber], [$record->fresh()->status, $record->fresh()->attempt_count]);
    }

    public function test_a_refused_claim_gives_no_attempt_that_could_finish_the_record(): void
    {
        $record = CropHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]); // inside the cooldown

        $this->assertNull($record->claimAttempt());
        // Even guessing the current number cannot finish it: only a "processing" attempt can be finished.
        $this->assertFalse($record->finishAttempt($record->attempt_count, ['status' => CropHealthRecord::STATUS_COMPLETED]));
        $this->assertSame(CropHealthRecord::STATUS_FAILED, $record->fresh()->status);
    }

    public function test_a_processing_request_without_a_start_time_counts_as_stuck_and_can_be_reclaimed(): void
    {
        $record = CropHealthRecord::factory()->processing()->create(['last_attempt_at' => null]);

        $this->assertTrue($record->isStuck());
        $this->assertTrue($record->canRetry());
        $this->assertSame(2, $record->claimAttempt());
    }

    public function test_the_retry_cooldown_counts_down_from_the_last_attempt(): void
    {
        $record = CropHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]);

        $this->assertSame(CropHealthRecord::RETRY_COOLDOWN_SECONDS, $record->retryWaitSeconds());
        $this->travel(CropHealthRecord::RETRY_COOLDOWN_SECONDS)->seconds();
        $this->assertSame(0, $record->retryWaitSeconds());
        $this->assertSame(0, CropHealthRecord::factory()->make()->retryWaitSeconds(), 'never tried: no wait');
    }

    public function test_the_stale_threshold_is_longer_than_the_ai_request_timeout(): void
    {
        // If a request still running were called "stuck", a second attempt could start while the first is still waiting.
        $this->assertGreaterThan((int) config('services.gemini.timeout'), CropHealthRecord::STALE_AFTER_SECONDS);
    }
}
