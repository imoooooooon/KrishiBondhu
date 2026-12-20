<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Models\Reminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PregnancyRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_pregnancy_dates_and_version_are_cast_after_database_round_trip(): void
    {
        $record = PregnancyRecord::factory()->create([
            'checked_on' => '2026-01-10',
            'expected_calving_on' => '2026-08-10',
            'next_check_on' => '2026-02-10',
            'actual_calving_on' => '2026-08-12',
            'status' => PregnancyRecord::STATUS_CALVED,
        ])->fresh();

        $this->assertSame('2026-01-10', $record->checked_on->toDateString());
        $this->assertSame('2026-08-10', $record->expected_calving_on->toDateString());
        $this->assertSame('2026-02-10', $record->next_check_on->toDateString());
        $this->assertSame('2026-08-12', $record->actual_calving_on->toDateString());
        $this->assertSame(1, $record->version);
        $this->assertNull($record->inseminationRecord);
        $this->assertTrue($record->isCalved());
        $this->assertTrue($record->isClosed());
        $this->assertFalse($record->isActive());
    }

    public function test_cattle_history_includes_closed_records_but_excludes_other_animals(): void
    {
        $cattle = Cattle::factory()->create();
        $active = PregnancyRecord::factory()->for($cattle, 'cattle')->create();
        $closed = PregnancyRecord::factory()->for($cattle, 'cattle')->create([
            'status' => PregnancyRecord::STATUS_NOT_PREGNANT,
        ]);
        $unrelated = PregnancyRecord::factory()->create();

        $this->assertTrue($active->cattle->is($cattle));
        $this->assertTrue($active->isActive());
        $this->assertFalse($closed->isActive());
        $this->assertTrue($closed->isClosed());
        $this->assertEqualsCanonicalizing(
            [$active->id, $closed->id],
            $cattle->pregnancyRecords()->pluck('id')->all(),
        );
        $this->assertFalse($cattle->pregnancyRecords()->whereKey($unrelated->id)->exists());
    }

    public function test_pregnancy_can_own_multiple_reminders_without_collecting_unrelated_reminders(): void
    {
        $record = PregnancyRecord::factory()->confirmed('2026-08-10')->create([
            'checked_on' => '2026-01-10',
        ]);
        $other = PregnancyRecord::factory()->for($record->cattle, 'cattle')->create();
        $userId = $record->cattle->farmer_id;

        $checkup = new Reminder(['title' => 'Pregnancy checkup', 'remind_on' => '2026-02-10']);
        $checkup->user_id = $userId;
        $record->reminders()->save($checkup);

        $calving = new Reminder(['title' => 'Expected calving', 'remind_on' => '2026-08-10']);
        $calving->user_id = $userId;
        $record->reminders()->save($calving);

        $unrelated = new Reminder(['title' => 'Other checkup', 'remind_on' => '2026-02-12']);
        $unrelated->user_id = $userId;
        $other->reminders()->save($unrelated);

        $this->assertTrue($record->isConfirmed());
        $this->assertTrue($record->isActive());
        $this->assertEqualsCanonicalizing(
            [$checkup->id, $calving->id],
            $record->reminders()->pluck('id')->all(),
        );
        $this->assertTrue($checkup->fresh()->source->is($record));
        $this->assertTrue($unrelated->fresh()->source->is($other));
    }
}
