<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PregnancyWriteRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_owner_can_register_confirm_and_record_calving_through_real_routes(): void
    {
        $cattle = Cattle::factory()->create();
        $today = CattleAge::today();
        $expected = now(CattleAge::TIMEZONE)->addMonths(6)->toDateString();
        $this->actingAs($cattle->farmer);

        $response = $this->post(route('cattle.pregnancies.store', $cattle), [
            'checked_on' => $today,
            'status' => PregnancyRecord::STATUS_PENDING,
        ]);

        $record = $cattle->pregnancyRecords()->sole();
        $response->assertRedirect(route('pregnancies.show', $record));
        $this->assertSame(PregnancyRecord::STATUS_PENDING, $record->status);

        $this->patch(route('pregnancies.update', $record), [
            'version' => $record->version,
            'checked_on' => $today,
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'expected_calving_on' => $expected,
        ])->assertRedirect(route('pregnancies.show', $record));

        $record->refresh();
        $this->assertTrue($record->isConfirmed());
        $this->assertSame($expected, $record->reminders()->where('source_event', 'pregnancy_calving')->sole()->remind_on->toDateString());

        $this->post(route('pregnancies.calving', $record), [
            'version' => $record->version,
            'actual_calving_on' => $today,
        ])->assertRedirect(route('pregnancies.show', $record));

        $record->refresh();
        $this->assertTrue($record->isCalved());
        $this->assertSame($today, $record->actual_calving_on->toDateString());
        $this->assertSame(3, $record->version);
        $this->assertFalse($record->reminders()->whereNull('completed_at')->exists());
    }

    public function test_another_farmer_cannot_write_to_the_owners_pregnancy_routes(): void
    {
        $record = PregnancyRecord::factory()->create();
        $other = Cattle::factory()->create()->farmer;
        $this->actingAs($other);

        $this->postJson(route('cattle.pregnancies.store', $record->cattle), [])
            ->assertNotFound();
        $this->patchJson(route('pregnancies.update', $record), [])
            ->assertNotFound();
        $this->postJson(route('pregnancies.calving', $record), [])
            ->assertNotFound();

        $this->assertSame(1, $record->fresh()->version);
        $this->assertSame(1, $record->cattle->pregnancyRecords()->count());
        $this->assertSame(PregnancyRecord::STATUS_PENDING, $record->fresh()->status);
    }
}
