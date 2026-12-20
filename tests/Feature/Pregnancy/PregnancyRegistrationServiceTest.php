<?php

namespace Tests\Feature\Pregnancy;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use App\Services\PregnancyRegistrationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PregnancyRegistrationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_registration_persists_the_record_for_the_selected_cattle(): void
    {
        $cattle = Cattle::factory()->create();
        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, $this->input());

        $this->assertDatabaseHas('pregnancy_records', [
            'id' => $record->id,
            'cattle_id' => $cattle->id,
            'status' => PregnancyRecord::STATUS_PENDING,
            'checked_on' => CattleAge::today(),
            'version' => 1,
        ]);
        $this->assertNull($record->fresh()->actual_calving_on);
    }

    public function test_second_active_registration_is_rejected_without_an_extra_record(): void
    {
        $cattle = Cattle::factory()->create();
        $service = app(PregnancyRegistrationService::class);
        $first = $service->register($cattle->farmer, $cattle, $this->input());

        try {
            $service->register($cattle->farmer, $cattle, $this->input());
            $this->fail('A second active pregnancy was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertSame([$first->id], $cattle->pregnancyRecords()->pluck('id')->all());
    }

    public function test_closed_history_does_not_block_a_new_active_pregnancy(): void
    {
        $cattle = Cattle::factory()->create();
        PregnancyRecord::factory()->for($cattle, 'cattle')->create([
            'status' => PregnancyRecord::STATUS_NOT_PREGNANT,
        ]);

        $record = app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, $this->input());

        $this->assertTrue($record->isActive());
        $this->assertSame(2, $cattle->pregnancyRecords()->count());
    }

    public function test_registration_refuses_a_non_female_animal(): void
    {
        $cattle = Cattle::factory()->create(['sex' => 'male']);

        try {
            app(PregnancyRegistrationService::class)->register($cattle->farmer, $cattle, $this->input());
            $this->fail('Registration accepted a male animal.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cattle_id', $exception->errors());
        }

        $this->assertFalse($cattle->pregnancyRecords()->exists());
    }

    public function test_registration_rechecks_ownership_before_writing(): void
    {
        $cattle = Cattle::factory()->create();
        $otherFarmer = Cattle::factory()->create()->farmer;

        try {
            app(PregnancyRegistrationService::class)->register($otherFarmer, $cattle, $this->input());
            $this->fail('Registration accepted another farmer.');
        } catch (AuthorizationException $exception) {
            $this->assertSame(404, $exception->status());
        }

        $this->assertFalse($cattle->pregnancyRecords()->exists());
    }

    private function input(): array
    {
        return [
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
        ];
    }
}
