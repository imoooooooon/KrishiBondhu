<?php

namespace Tests\Unit;

use App\Models\PregnancyRecord;
use Tests\TestCase;

class PregnancyStatusTransitionTest extends TestCase
{
    public function test_only_approved_status_changes_are_allowed(): void
    {
        $allowed = [
            PregnancyRecord::STATUS_PENDING => [PregnancyRecord::STATUS_CONFIRMED, PregnancyRecord::STATUS_NOT_PREGNANT],
            PregnancyRecord::STATUS_CONFIRMED => [PregnancyRecord::STATUS_CALVED, PregnancyRecord::STATUS_NOT_PREGNANT],
            PregnancyRecord::STATUS_NOT_PREGNANT => [],
            PregnancyRecord::STATUS_CALVED => [],
            'invalid' => [],
        ];

        foreach ($allowed as $from => $targets) {
            $record = new PregnancyRecord;
            $record->status = $from;

            foreach (array_keys($allowed) as $to) {
                $this->assertSame(in_array($to, $targets, true), $record->canTransitionTo($to), "$from -> $to");
            }
        }
    }
}
