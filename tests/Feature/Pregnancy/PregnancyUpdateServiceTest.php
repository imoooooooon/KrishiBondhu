<?php

namespace Tests\Feature\Pregnancy;

use App\Models\PregnancyRecord;
use App\Services\PregnancyUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class PregnancyUpdateServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_saved_edit_increments_version_and_stale_edit_cannot_overwrite_it(): void
    {
        $record = PregnancyRecord::factory()->create();
        $actor = $record->cattle->farmer;
        $service = app(PregnancyUpdateService::class);
        $input = $this->input($record);

        $saved = $service->update($actor, $record, array_replace($input, ['notes' => 'First edit']));
        $this->assertSame(2, $saved->version);

        try {
            $service->update($actor, $record, array_replace($input, ['notes' => 'Stale edit']));
            $this->fail('A stale edit was accepted.');
        } catch (ConflictHttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        $this->assertSame('First edit', $record->fresh()->notes);
        $this->assertSame(2, $record->fresh()->version);
    }

    public function test_unchanged_update_keeps_the_current_version(): void
    {
        $record = PregnancyRecord::factory()->create();
        $saved = app(PregnancyUpdateService::class)->update($record->cattle->farmer, $record, $this->input($record));

        $this->assertSame(1, $saved->version);
        $this->assertSame(1, $record->fresh()->version);
    }

    public function test_closed_record_cannot_be_reopened_even_with_current_version(): void
    {
        $record = PregnancyRecord::factory()->create();
        $actor = $record->cattle->farmer;
        $service = app(PregnancyUpdateService::class);
        $closed = $service->update($actor, $record, array_replace($this->input($record), [
            'status' => PregnancyRecord::STATUS_NOT_PREGNANT,
        ]));

        try {
            $service->update($actor, $closed, array_replace($this->input($closed), [
                'status' => PregnancyRecord::STATUS_PENDING,
            ]));
            $this->fail('A closed record was reopened.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertSame(PregnancyRecord::STATUS_NOT_PREGNANT, $record->fresh()->status);
        $this->assertSame(2, $record->fresh()->version);
    }

    private function input(PregnancyRecord $record): array
    {
        return [
            'version' => $record->version,
            'checked_on' => $record->checked_on->toDateString(),
            'status' => $record->status,
            'expected_calving_on' => $record->expected_calving_on?->toDateString(),
            'next_check_on' => $record->next_check_on?->toDateString(),
            'insemination_record_id' => $record->insemination_record_id,
            'notes' => $record->notes,
        ];
    }
}
