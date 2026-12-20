<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use App\Services\PregnancyRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PregnancyRegistrationReminderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_registration_schedules_a_checkup_for_the_cattle_owner(): void
    {
        $cattle = Cattle::factory()->create();
        $date = now(CattleAge::TIMEZONE)->addDays(14)->toDateString();

        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
            'next_check_on' => $date,
        ]);

        $reminder = $record->reminders()->sole();
        $this->assertSame($cattle->farmer_id, $reminder->user_id);
        $this->assertSame('pregnancy_checkup', $reminder->source_event);
        $this->assertSame($date, $reminder->remind_on->toDateString());
        $this->assertTrue($reminder->source->is($record));
        $this->assertFalse($reminder->isDone());
    }

    public function test_registration_without_a_checkup_date_does_not_create_a_reminder(): void
    {
        $cattle = Cattle::factory()->create();

        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
        ]);

        $this->assertFalse($record->reminders()->exists());
    }

    public function test_confirmed_registration_schedules_distinct_checkup_and_calving_reminders(): void
    {
        $cattle = Cattle::factory()->create();
        $checkupDate = now(CattleAge::TIMEZONE)->addDays(14)->toDateString();
        $calvingDate = now(CattleAge::TIMEZONE)->addMonths(6)->toDateString();

        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'next_check_on' => $checkupDate,
            'expected_calving_on' => $calvingDate,
        ]);

        $reminders = $record->reminders()->get()->keyBy('source_event');
        $this->assertSame(2, $record->reminders()->count());
        $this->assertSame($checkupDate, $reminders['pregnancy_checkup']->remind_on->toDateString());
        $calving = $reminders['pregnancy_calving'];
        $this->assertSame($calvingDate, $calving->remind_on->toDateString());
        $this->assertSame($cattle->farmer_id, $calving->user_id);
        $this->assertTrue($calving->source->is($record));
        $this->assertFalse($calving->isDone());
    }

    public function test_pending_registration_does_not_schedule_a_calving_reminder(): void
    {
        $cattle = Cattle::factory()->create();

        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
            'expected_calving_on' => now(CattleAge::TIMEZONE)->addMonths(6)->toDateString(),
        ]);

        $this->assertFalse($record->reminders()->exists());
    }

    public function test_closed_registration_does_not_schedule_reminders(): void
    {
        $cattle = Cattle::factory()->create();

        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_NOT_PREGNANT,
            'next_check_on' => now(CattleAge::TIMEZONE)->addDays(14)->toDateString(),
            'expected_calving_on' => now(CattleAge::TIMEZONE)->addMonths(6)->toDateString(),
        ]);

        $this->assertTrue($record->isClosed());
        $this->assertFalse($record->reminders()->exists());
    }
}
