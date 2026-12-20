<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use App\Services\PregnancyRegistrationService;
use App\Services\PregnancyUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PregnancyReminderSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_rescheduling_updates_existing_pending_reminders_without_duplicates(): void
    {
        $cattle = Cattle::factory()->create();
        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'next_check_on' => now(CattleAge::TIMEZONE)->addDays(14)->toDateString(),
            'expected_calving_on' => now(CattleAge::TIMEZONE)->addMonths(6)->toDateString(),
        ]);
        $before = $record->reminders()->get()->keyBy('source_event');
        $checkup = now(CattleAge::TIMEZONE)->addDays(21)->toDateString();
        $calving = now(CattleAge::TIMEZONE)->addMonths(7)->toDateString();

        app(PregnancyUpdateService::class)->update($cattle->farmer, $record, [
            'version' => $record->version,
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'next_check_on' => $checkup,
            'expected_calving_on' => $calving,
        ]);

        $after = $record->reminders()->get()->keyBy('source_event');
        $this->assertSame(2, $record->reminders()->count());
        $this->assertSame($before['pregnancy_checkup']->id, $after['pregnancy_checkup']->id);
        $this->assertSame($before['pregnancy_calving']->id, $after['pregnancy_calving']->id);
        $this->assertSame($checkup, $after['pregnancy_checkup']->remind_on->toDateString());
        $this->assertSame($calving, $after['pregnancy_calving']->remind_on->toDateString());
    }

    public function test_confirming_a_pending_record_schedules_one_calving_reminder(): void
    {
        $cattle = Cattle::factory()->create();
        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
        ]);
        $date = now(CattleAge::TIMEZONE)->addMonths(6)->toDateString();
        $input = [
            'version' => $record->version,
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'expected_calving_on' => $date,
        ];
        $service = app(PregnancyUpdateService::class);
        $saved = $service->update($cattle->farmer, $record, $input);
        $input['version'] = $saved->version;
        $service->update($cattle->farmer, $saved, $input);

        $reminder = $record->reminders()->where('source_event', 'pregnancy_calving')->sole();
        $this->assertSame($date, $reminder->remind_on->toDateString());
        $this->assertSame($cattle->farmer_id, $reminder->user_id);
        $this->assertFalse($reminder->isDone());
    }

    public function test_confirmation_schedules_calving_when_expected_date_is_unchanged(): void
    {
        $cattle = Cattle::factory()->create();
        $date = now(CattleAge::TIMEZONE)->addMonths(6)->toDateString();
        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
            'expected_calving_on' => $date,
        ]);

        app(PregnancyUpdateService::class)->update($cattle->farmer, $record, [
            'version' => $record->version,
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'expected_calving_on' => $date,
        ]);

        $this->assertSame($date, $record->reminders()->where('source_event', 'pregnancy_calving')->sole()->remind_on->toDateString());
    }

    public function test_completed_calving_reminder_is_not_reopened_or_duplicated(): void
    {
        $cattle = Cattle::factory()->create();
        $date = now(CattleAge::TIMEZONE)->addMonths(6)->toDateString();
        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'expected_calving_on' => $date,
        ]);
        $reminder = $record->reminders()->sole();
        $reminder->completed_at = now();
        $reminder->save();

        app(PregnancyUpdateService::class)->update($cattle->farmer, $record, [
            'version' => $record->version,
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'expected_calving_on' => now(CattleAge::TIMEZONE)->addMonths(7)->toDateString(),
        ]);

        $this->assertSame(1, $record->reminders()->count());
        $this->assertSame($date, $reminder->fresh()->remind_on->toDateString());
        $this->assertTrue($reminder->fresh()->isDone());
    }

    public function test_adding_a_checkup_date_creates_a_missing_reminder(): void
    {
        $cattle = Cattle::factory()->create();
        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
        ]);
        $date = now(CattleAge::TIMEZONE)->addDays(14)->toDateString();

        app(PregnancyUpdateService::class)->update($cattle->farmer, $record, [
            'version' => $record->version,
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
            'next_check_on' => $date,
        ]);

        $this->assertSame($date, $record->reminders()->where('source_event', 'pregnancy_checkup')->sole()->remind_on->toDateString());
    }
}
