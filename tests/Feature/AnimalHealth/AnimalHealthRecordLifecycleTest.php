<?php

namespace Tests\Feature\AnimalHealth;

use App\Exceptions\AiGuidanceException;
use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * F17 T1: the request lifecycle rules on AnimalHealthRecord (claiming, finishing, retries, duplicates, urgency).
 *
 * Concurrency here is SIMULATED in one process: two model objects for the same row stand in for two web requests,
 * and the clock is moved with travel(). It proves the conditions inside the single UPDATE statements; it is not a
 * test with two real simultaneous database connections.
 */
class AnimalHealthRecordLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The database keeps whole seconds only; a test that crossed into the next second would see 29 s instead of 30 s.
        $this->freezeSecond();
    }

    public function test_an_assessment_is_saved_with_all_its_fields_and_json_lists(): void
    {
        $record = AnimalHealthRecord::factory()->create([
            'species' => 'goat', 'animal_label' => 'Lali', 'age_group' => 'young',
            'symptoms' => ['code_a', 'code_b'], 'symptom_duration' => '4_7_days', 'eating' => 'not_eating', 'drinking' => 'less',
            'photo_path' => AnimalHealthRecord::PHOTO_DIRECTORY.'/abc-display.jpg', 'urgency_reasons' => ['reason_a', 'reason_b'],
        ])->fresh();

        $this->assertSame(['goat', 'Lali', 'young', '4_7_days', 'not_eating', 'less'],
            [$record->species, $record->animal_label, $record->age_group, $record->symptom_duration, $record->eating, $record->drinking]);
        $this->assertSame(['code_a', 'code_b'], $record->symptoms);
        $this->assertSame(['reason_a', 'reason_b'], $record->urgency_reasons);
        $this->assertSame(AnimalHealthRecord::PHOTO_DIRECTORY.'/abc-display.jpg', $record->photo_path);
        $this->assertSame([AnimalHealthRecord::STATUS_PENDING, 0, 'en'], [$record->status, $record->attempt_count, $record->locale]);
    }

    public function test_the_photo_and_the_animal_label_are_optional(): void
    {
        $record = AnimalHealthRecord::factory()->create(['photo_path' => null, 'animal_label' => null])->fresh();

        $this->assertNull($record->photo_path);
        $this->assertNull($record->animal_label);
    }

    public function test_an_assessment_cannot_be_saved_without_an_urgency(): void
    {
        // No default: an assessment must never start out as "safe" before the rules have run.
        $this->expectException(QueryException::class);
        AnimalHealthRecord::factory()->create(['urgency' => null]);
    }

    public function test_the_same_submission_token_is_saved_only_once_per_farmer(): void
    {
        $first = AnimalHealthRecord::factory()->create();

        // Another farmer may (by chance) use the same token: the rule is per farmer.
        AnimalHealthRecord::factory()->create(['submission_token' => $first->submission_token]);

        $this->expectException(UniqueConstraintViolationException::class);
        AnimalHealthRecord::factory()->for($first->farmer, 'farmer')->create(['submission_token' => $first->submission_token]);
    }

    public function test_the_owner_relation_and_protected_fields(): void
    {
        $farmer = User::factory()->withRoles(Role::FARMER)->create();
        $record = AnimalHealthRecord::factory()->for($farmer, 'farmer')->create();

        $this->assertTrue($record->farmer->is($farmer));

        // A form can never set the owner, urgency, status, answer or attempt counters through mass assignment.
        $filled = new AnimalHealthRecord([
            'farmer_id' => 999, 'urgency' => 'monitor', 'urgency_reasons' => ['x'], 'status' => 'completed',
            'guidance' => ['x'], 'attempt_count' => 3, 'photo_path' => 'x.jpg', 'ai_model' => 'x', 'species' => 'cow',
        ]);
        $this->assertEquals(['species' => 'cow', 'status' => 'pending', 'attempt_count' => 0], $filled->getAttributes());
    }

    public function test_a_pending_assessment_is_claimed_once_and_a_second_claim_is_refused(): void
    {
        $record = AnimalHealthRecord::factory()->create();
        $sameRowInAnotherRequest = AnimalHealthRecord::find($record->id);

        $this->assertSame(1, $record->claimAttempt());
        $this->assertSame([AnimalHealthRecord::STATUS_PROCESSING, 1], [$record->status, $record->attempt_count]);

        $this->assertNull($sameRowInAnotherRequest->claimAttempt(), 'an attempt is already running');
        $this->assertSame(1, $record->fresh()->attempt_count);
    }

    public function test_completed_and_exhausted_assessments_cannot_be_claimed(): void
    {
        $completed = AnimalHealthRecord::factory()->completed()->create();
        $usedUp = AnimalHealthRecord::factory()->failed(attempts: AnimalHealthRecord::MAX_ATTEMPTS)->create();

        $this->assertNull($completed->claimAttempt());
        $this->assertFalse($completed->canRetry());
        $this->assertNull($usedUp->claimAttempt());
        $this->assertFalse($usedUp->canRetry());
        $this->assertSame(AnimalHealthRecord::MAX_ATTEMPTS, $usedUp->fresh()->attempt_count);
    }

    public function test_a_failed_assessment_with_attempts_left_is_claimed_again_after_the_cooldown(): void
    {
        $record = AnimalHealthRecord::factory()->failed(AiGuidanceException::RATE_LIMITED, attempts: 2)->create();

        $this->assertTrue($record->canRetry());
        $this->assertSame(3, $record->claimAttempt());
        $this->assertSame([AnimalHealthRecord::STATUS_PROCESSING, 3, null], [$record->status, $record->attempt_count, $record->error_code]);
    }

    public function test_a_direct_claim_cannot_skip_the_cooldown_and_it_ends_exactly_at_thirty_seconds(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]);

        // Eligible in principle (the button is shown with a wait), but the database claim refuses it for now.
        $this->assertTrue($record->canRetry());
        $this->assertSame(AnimalHealthRecord::RETRY_COOLDOWN_SECONDS, $record->retryWaitSeconds());
        $this->assertNull($record->claimAttempt());

        $this->travel(AnimalHealthRecord::RETRY_COOLDOWN_SECONDS - 1)->seconds();
        $this->assertSame(1, $record->retryWaitSeconds());
        $this->assertNull($record->claimAttempt(), 'one second early');

        $this->travel(1)->seconds();
        $this->assertSame(0, $record->retryWaitSeconds());
        $this->assertSame(2, $record->claimAttempt());
    }

    public function test_a_stuck_assessment_is_reclaimed_and_the_old_attempt_cannot_overwrite_the_new_result(): void
    {
        $record = AnimalHealthRecord::factory()->create();
        $oldAttempt = AnimalHealthRecord::find($record->id);
        $oldNumber = $oldAttempt->claimAttempt(); // attempt 1 starts, then hangs
        $this->assertSame(1, $oldNumber);

        $this->travel(AnimalHealthRecord::STALE_AFTER_SECONDS - 1)->seconds();
        $this->assertNull(AnimalHealthRecord::find($record->id)->claimAttempt(), 'not stale yet');

        $this->travel(1)->seconds();
        $newAttempt = AnimalHealthRecord::find($record->id);
        $this->assertTrue($newAttempt->isStuck());
        $newNumber = $newAttempt->claimAttempt();
        $this->assertSame(2, $newNumber);
        $this->assertTrue($newAttempt->finishAttempt($newNumber, ['status' => AnimalHealthRecord::STATUS_COMPLETED, 'guidance' => json_encode(['new'])]));

        // The old object is refreshed (it now holds attempt_count = 2), but it still finishes with ITS number, 1.
        $oldAttempt->refresh();
        $this->assertSame(2, $oldAttempt->attempt_count);
        $this->assertFalse($oldAttempt->finishAttempt($oldNumber, ['status' => AnimalHealthRecord::STATUS_FAILED, 'error_code' => AiGuidanceException::TIMEOUT]));
        $this->assertSame([AnimalHealthRecord::STATUS_COMPLETED, ['new'], null], [$oldAttempt->status, $oldAttempt->guidance, $oldAttempt->error_code]);
    }

    public function test_an_old_attempt_cannot_overwrite_a_newer_running_attempt(): void
    {
        $record = AnimalHealthRecord::factory()->create();
        $oldNumber = $record->claimAttempt();
        $this->travel(AnimalHealthRecord::STALE_AFTER_SECONDS + 1)->seconds();
        $newNumber = AnimalHealthRecord::find($record->id)->claimAttempt(); // attempt 2 is still running

        $this->assertFalse($record->fresh()->finishAttempt($oldNumber, ['status' => AnimalHealthRecord::STATUS_COMPLETED]));
        $this->assertSame([AnimalHealthRecord::STATUS_PROCESSING, $newNumber], [$record->fresh()->status, $record->fresh()->attempt_count]);
    }

    public function test_a_refused_claim_gives_no_attempt_that_could_finish_the_assessment(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]); // inside the cooldown

        $this->assertNull($record->claimAttempt());
        // Even guessing the current number cannot finish it: only a "processing" attempt can be finished.
        $this->assertFalse($record->finishAttempt($record->attempt_count, ['status' => AnimalHealthRecord::STATUS_COMPLETED]));
        $this->assertSame(AnimalHealthRecord::STATUS_FAILED, $record->fresh()->status);
    }

    public function test_a_processing_assessment_without_a_start_time_counts_as_stuck_and_can_be_reclaimed(): void
    {
        $record = AnimalHealthRecord::factory()->processing()->create(['last_attempt_at' => null]);

        $this->assertTrue($record->isStuck());
        $this->assertTrue($record->canRetry());
        $this->assertSame(2, $record->claimAttempt());
    }

    public function test_finishing_an_attempt_never_changes_the_urgency_or_the_farmers_answers(): void
    {
        $record = AnimalHealthRecord::factory()->create([
            'urgency' => AnimalHealthRecord::URGENCY_VET_NEEDED, 'urgency_reasons' => ['reason_a'], 'symptoms' => ['code_a'], 'description' => 'Original words.',
        ]);
        $attempt = $record->claimAttempt();

        // Even if the result data tried to change the urgency (up or down) or the input, only the AI result fields are written.
        $this->assertTrue($record->finishAttempt($attempt, [
            'status' => AnimalHealthRecord::STATUS_COMPLETED, 'guidance' => json_encode(['summary' => 'ok']),
            'urgency' => AnimalHealthRecord::URGENCY_MONITOR, 'urgency_reasons' => json_encode([]),
            'symptoms' => json_encode(['changed']), 'description' => 'Changed', 'farmer_id' => 999,
        ]));

        $fresh = $record->fresh();
        $this->assertSame(AnimalHealthRecord::STATUS_COMPLETED, $fresh->status);
        $this->assertSame([AnimalHealthRecord::URGENCY_VET_NEEDED, ['reason_a'], ['code_a'], 'Original words.', $record->farmer_id],
            [$fresh->urgency, $fresh->urgency_reasons, $fresh->symptoms, $fresh->description, $fresh->farmer_id]);
    }

    /** @return array<string, array{0: callable}> */
    public static function emergencyRecordsInEveryStatus(): array
    {
        $emergency = AnimalHealthRecord::URGENCY_EMERGENCY;

        return [
            'emergency left pending' => [fn () => AnimalHealthRecord::factory()->create(['urgency' => $emergency])],
            'emergency failed, cooldown over' => [fn () => AnimalHealthRecord::factory()->failed()->create(['urgency' => $emergency])],
            'emergency stuck in processing' => [fn () => AnimalHealthRecord::factory()->processing()->create(['urgency' => $emergency, 'last_attempt_at' => now()->subSeconds(AnimalHealthRecord::STALE_AFTER_SECONDS)])],
            'emergency skipped' => [fn () => AnimalHealthRecord::factory()->skipped()->create()],
        ];
    }

    #[DataProvider('emergencyRecordsInEveryStatus')]
    public function test_an_emergency_can_never_be_claimed_or_retried_whatever_its_status(callable $make): void
    {
        $record = $make();
        $attemptsBefore = $record->attempt_count;

        $this->assertFalse($record->canRetry());
        $this->assertFalse(AnimalHealthRecord::query()->whereKey($record->id)->claimable()->exists());
        $this->assertNull($record->claimAttempt(), 'the database claim itself refuses an emergency');
        $this->assertSame($attemptsBefore, $record->fresh()->attempt_count);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function resultsThatDoNotEndTheAttempt(): array
    {
        return [
            'empty result' => [[]],
            'no status' => [['guidance' => json_encode(['summary' => 'x'])]],
            'still processing' => [['status' => AnimalHealthRecord::STATUS_PROCESSING]],
            'back to pending' => [['status' => AnimalHealthRecord::STATUS_PENDING]],
            'unknown status' => [['status' => 'done']],
        ];
    }

    #[DataProvider('resultsThatDoNotEndTheAttempt')]
    public function test_only_completed_or_failed_can_end_an_attempt(array $changes): void
    {
        $record = AnimalHealthRecord::factory()->create();
        $attempt = $record->claimAttempt();

        $this->assertFalse($record->finishAttempt($attempt, $changes));

        $fresh = $record->fresh();
        $this->assertSame([AnimalHealthRecord::STATUS_PROCESSING, 1, null], [$fresh->status, $fresh->attempt_count, $fresh->guidance], 'nothing was written');
        $this->assertTrue($fresh->finishAttempt($attempt, ['status' => AnimalHealthRecord::STATUS_FAILED, 'error_code' => 'timeout']), 'the attempt can still end properly');
    }

    /** @return array<string, array{0: callable}> */
    public static function lifecycleStates(): array
    {
        return [
            'pending' => [fn () => AnimalHealthRecord::factory()->create()],
            'failed, in cooldown' => [fn () => AnimalHealthRecord::factory()->failed()->create(['last_attempt_at' => now()->subSeconds(10)])],
            'failed, cooldown over' => [fn () => AnimalHealthRecord::factory()->failed()->create()],
            'failed, attempts used up' => [fn () => AnimalHealthRecord::factory()->failed(attempts: AnimalHealthRecord::MAX_ATTEMPTS)->create()],
            'processing now' => [fn () => AnimalHealthRecord::factory()->processing()->create()],
            'processing, stuck' => [fn () => AnimalHealthRecord::factory()->processing()->create(['last_attempt_at' => now()->subSeconds(AnimalHealthRecord::STALE_AFTER_SECONDS)])],
            'processing, no start time' => [fn () => AnimalHealthRecord::factory()->processing()->create(['last_attempt_at' => null])],
            'completed' => [fn () => AnimalHealthRecord::factory()->completed()->create()],
            'skipped (emergency)' => [fn () => AnimalHealthRecord::factory()->skipped()->create()],
            'emergency failed, cooldown over' => [fn () => AnimalHealthRecord::factory()->failed()->create(['urgency' => AnimalHealthRecord::URGENCY_EMERGENCY])],
        ];
    }

    public function test_a_skipped_emergency_is_never_claimed_retried_or_finished(): void
    {
        $record = AnimalHealthRecord::factory()->skipped()->create();

        $this->assertTrue($record->isSkipped());
        $this->assertFalse($record->canRetry());
        $this->assertNull($record->claimAttempt());
        $this->assertFalse($record->finishAttempt(1, ['status' => AnimalHealthRecord::STATUS_COMPLETED]));
        $this->assertSame([AnimalHealthRecord::STATUS_SKIPPED, 0, null], [$record->fresh()->status, $record->fresh()->attempt_count, $record->fresh()->guidance]);
    }

    #[DataProvider('lifecycleStates')]
    public function test_the_page_helpers_agree_with_the_database_claim_in_every_state(callable $make): void
    {
        $record = $make();

        $helpersSayNow = $record->canRetry() && $record->retryWaitSeconds() === 0;
        $databaseSaysNow = AnimalHealthRecord::query()->whereKey($record->id)->claimable()->exists();

        $this->assertSame($databaseSaysNow, $helpersSayNow);
    }

    public function test_the_cooldown_counts_down_from_the_last_attempt(): void
    {
        $record = AnimalHealthRecord::factory()->failed()->create(['last_attempt_at' => now()]);

        $this->assertSame(AnimalHealthRecord::RETRY_COOLDOWN_SECONDS, $record->retryWaitSeconds());
        $this->travel(AnimalHealthRecord::RETRY_COOLDOWN_SECONDS)->seconds();
        $this->assertSame(0, $record->retryWaitSeconds());
        $this->assertSame(0, AnimalHealthRecord::factory()->make()->retryWaitSeconds(), 'never tried: no wait');
    }

    public function test_the_stale_threshold_is_longer_than_the_ai_request_timeout(): void
    {
        // If a request still running were called "stuck", a second attempt could start while the first is still waiting.
        $this->assertGreaterThan((int) config('services.gemini.timeout'), AnimalHealthRecord::STALE_AFTER_SECONDS);
    }
}
