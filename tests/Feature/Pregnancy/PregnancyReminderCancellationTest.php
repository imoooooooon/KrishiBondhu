<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Models\Reminder;
use App\Services\CattleAge;
use App\Services\PregnancyCalvingService;
use App\Services\PregnancyRegistrationService;
use App\Services\PregnancyUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PregnancyReminderCancellationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_not_pregnant_closure_removes_only_pending_reminders_for_that_record(): void
    {
        $record = $this->confirmedPregnancy();
        $other = $this->confirmedPregnancy();
        $completed = $record->reminders()->where('source_event', 'pregnancy_checkup')->sole();
        $completed->completed_at = now();
        $completed->save();
        $pending = $record->reminders()->where('source_event', 'pregnancy_calving')->sole();
        $unrelated = new Reminder(['title' => 'Unrelated follow-up', 'remind_on' => CattleAge::today()]);
        $unrelated->user_id = $record->cattle->farmer_id;
        $unrelated->save();

        app(PregnancyUpdateService::class)->update($record->cattle->farmer, $record, [
            'version' => $record->version,
            'checked_on' => $record->checked_on->toDateString(),
            'status' => PregnancyRecord::STATUS_NOT_PREGNANT,
        ]);

        $this->assertDatabaseMissing('reminders', ['id' => $pending->id]);
        $this->assertTrue($completed->fresh()->isDone());
        $this->assertSame(1, $record->reminders()->count());
        $this->assertSame(2, $other->reminders()->count());
        $this->assertDatabaseHas('reminders', ['id' => $unrelated->id]);
        $this->assertSame(PregnancyRecord::STATUS_NOT_PREGNANT, $record->fresh()->status);
    }

    public function test_calving_closure_removes_pending_checkup_and_calving_reminders(): void
    {
        $record = $this->confirmedPregnancy();
        $this->assertSame(2, $record->reminders()->count());

        app(PregnancyCalvingService::class)->record($record->cattle->farmer, $record, [
            'version' => $record->version,
            'actual_calving_on' => CattleAge::today(),
        ]);

        $this->assertFalse($record->reminders()->exists());
        $this->assertTrue($record->fresh()->isCalved());
    }

    public function test_removing_checkup_date_cancels_only_pending_checkup_and_allows_rescheduling(): void
    {
        $record = $this->confirmedPregnancy();
        $checkup = $record->reminders()->where('source_event', 'pregnancy_checkup')->sole();
        $calving = $record->reminders()->where('source_event', 'pregnancy_calving')->sole();
        $service = app(PregnancyUpdateService::class);
        $input = [
            'version' => $record->version,
            'checked_on' => $record->checked_on->toDateString(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'expected_calving_on' => $record->expected_calving_on->toDateString(),
            'next_check_on' => null,
        ];

        $saved = $service->update($record->cattle->farmer, $record, $input);

        $this->assertNull($saved->next_check_on);
        $this->assertDatabaseMissing('reminders', ['id' => $checkup->id]);
        $this->assertDatabaseHas('reminders', ['id' => $calving->id]);
        $this->assertSame(1, $record->reminders()->count());

        $input['version'] = $saved->version;
        $input['next_check_on'] = now(CattleAge::TIMEZONE)->addDays(21)->toDateString();
        $service->update($record->cattle->farmer, $saved, $input);

        $this->assertSame(2, $record->reminders()->count());
        $this->assertSame($input['next_check_on'], $record->reminders()->where('source_event', 'pregnancy_checkup')->sole()->remind_on->toDateString());
    }

    public function test_removing_checkup_date_preserves_completed_checkup_history(): void
    {
        $record = $this->confirmedPregnancy();
        $checkup = $record->reminders()->where('source_event', 'pregnancy_checkup')->sole();
        $checkup->completed_at = now();
        $checkup->save();
        $date = $checkup->remind_on->toDateString();

        app(PregnancyUpdateService::class)->update($record->cattle->farmer, $record, [
            'version' => $record->version,
            'checked_on' => $record->checked_on->toDateString(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'expected_calving_on' => $record->expected_calving_on->toDateString(),
            'next_check_on' => null,
        ]);

        $this->assertTrue($checkup->fresh()->isDone());
        $this->assertSame($date, $checkup->fresh()->remind_on->toDateString());
        $this->assertSame(2, $record->reminders()->count());
    }

    private function confirmedPregnancy(): PregnancyRecord
    {
        $cattle = Cattle::factory()->create();

        return app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'next_check_on' => now(CattleAge::TIMEZONE)->addDays(14)->toDateString(),
            'expected_calving_on' => now(CattleAge::TIMEZONE)->addMonths(6)->toDateString(),
        ]);
    }
}
