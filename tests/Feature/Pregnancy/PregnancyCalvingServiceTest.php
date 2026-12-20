<?php

namespace Tests\Feature\Pregnancy;

use App\Models\PregnancyRecord;
use App\Services\PregnancyCalvingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class PregnancyCalvingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(now('Asia/Dhaka')->setDate(2026, 12, 20)->setTime(12, 0));
    }

    public function test_calving_closes_the_record_and_preserves_the_expected_date(): void
    {
        $record = $this->confirmedRecord();
        $saved = app(PregnancyCalvingService::class)->record($record->cattle->farmer, $record, [
            'version' => 1,
            'actual_calving_on' => '2026-12-18',
        ])->fresh();

        $this->assertTrue($saved->isCalved());
        $this->assertTrue($saved->isClosed());
        $this->assertSame('2026-12-18', $saved->actual_calving_on->toDateString());
        $this->assertSame('2026-12-19', $saved->expected_calving_on->toDateString());
        $this->assertSame(2, $saved->version);
    }

    public function test_future_or_precheck_calving_dates_do_not_change_the_record(): void
    {
        $record = $this->confirmedRecord();

        foreach (['2026-12-21', '2026-09-30'] as $date) {
            try {
                app(PregnancyCalvingService::class)->record($record->cattle->farmer, $record, [
                    'version' => 1,
                    'actual_calving_on' => $date,
                ]);
                $this->fail('An invalid calving date was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('actual_calving_on', $exception->errors());
            }
        }

        $this->assertTrue($record->fresh()->isConfirmed());
        $this->assertNull($record->fresh()->actual_calving_on);
        $this->assertSame(1, $record->fresh()->version);
    }

    public function test_pending_pregnancy_cannot_be_closed_as_calved(): void
    {
        $record = PregnancyRecord::factory()->create(['checked_on' => '2026-10-01']);

        try {
            app(PregnancyCalvingService::class)->record($record->cattle->farmer, $record, [
                'version' => 1,
                'actual_calving_on' => '2026-12-18',
            ]);
            $this->fail('A pending pregnancy was recorded as calved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('actual_calving_on', $exception->errors());
        }

        $this->assertSame(PregnancyRecord::STATUS_PENDING, $record->fresh()->status);
        $this->assertNull($record->fresh()->actual_calving_on);
    }

    public function test_stale_version_cannot_overwrite_a_completed_calving(): void
    {
        $record = $this->confirmedRecord();
        $service = app(PregnancyCalvingService::class);
        $service->record($record->cattle->farmer, $record, [
            'version' => 1,
            'actual_calving_on' => '2026-12-18',
        ]);

        try {
            $service->record($record->cattle->farmer, $record, [
                'version' => 1,
                'actual_calving_on' => '2026-12-19',
            ]);
            $this->fail('A stale calving submission was accepted.');
        } catch (ConflictHttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertSame('2026-12-18', $record->fresh()->actual_calving_on->toDateString());
        $this->assertSame(2, $record->fresh()->version);
    }

    private function confirmedRecord(): PregnancyRecord
    {
        return PregnancyRecord::factory()->confirmed('2026-12-19')->create([
            'checked_on' => '2026-10-01',
        ]);
    }
}
