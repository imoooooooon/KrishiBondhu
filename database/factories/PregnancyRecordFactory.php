<?php

namespace Database\Factories;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test fixtures for F10. Default: a pending check for an active female animal.
 * Call Storage::fake('local') before creating the associated cattle fixture.
 *
 * @extends Factory<PregnancyRecord>
 */
class PregnancyRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cattle_id' => Cattle::factory(),
            'insemination_record_id' => null,
            'checked_on' => CattleAge::today(),
            'status' => PregnancyRecord::STATUS_PENDING,
            'expected_calving_on' => null,
            'next_check_on' => null,
            'actual_calving_on' => null,
            'notes' => null,
            'version' => 1,
        ];
    }

    public function confirmed(string $expectedCalvingOn): static
    {
        return $this->state([
            'status' => PregnancyRecord::STATUS_CONFIRMED,
            'expected_calving_on' => $expectedCalvingOn,
        ]);
    }
}
