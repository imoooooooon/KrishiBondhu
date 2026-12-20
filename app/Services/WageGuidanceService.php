<?php

namespace App\Services;

use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;

/**
 * "What is usually agreed for this kind of work?" (F21, issue #119). Shown to both sides, so they start from the same number.
 *
 * Compares only like with like: confirmed bookings of the last 90 days with the same work type and the same wage basis
 * (and the same unit). Task wages and the "other" work type get no guidance: those jobs differ too much.
 *
 * Privacy: one person's wage must not be readable from it. Nothing is shown for fewer than 5 bookings, or when they
 * come from fewer than 3 farmers or 3 applicants; the lowest and highest quarter is left out; and the result is
 * rounded outwards to 10 taka.
 */
class WageGuidanceService
{
    public const DAYS = 90;

    public const MIN_BOOKINGS = 5;

    public const MIN_PEOPLE = 3;

    /** @return array{low: int, high: int, count: int}|null null when there is not enough to compare with */
    public function for(string $workType, string $wageBasis, ?string $unitLabel): ?array
    {
        if ($wageBasis === 'task' || $workType === 'other') {
            return null;
        }

        $bookings = Booking::query()
            ->where('status', Booking::STATUS_CONFIRMED)
            ->where('confirmed_at', '>=', now()->subDays(self::DAYS))
            ->where('wage_basis', $wageBasis)
            ->when($wageBasis === 'unit', fn (Builder $query) => $query->where('unit_label', $unitLabel))
            ->whereHas('job', fn (Builder $job) => $job->where('work_type', $workType))
            ->orderBy('wage_amount')
            ->get(['farmer_id', 'applicant_id', 'wage_amount']);

        $count = $bookings->count();
        if ($count < self::MIN_BOOKINGS
            || $bookings->unique('farmer_id')->count() < self::MIN_PEOPLE
            || $bookings->unique('applicant_id')->count() < self::MIN_PEOPLE) {
            return null;
        }

        // The middle half: skip a quarter of the bookings at each end, so one unusual wage does not move the range.
        $skip = intdiv($count, 4);

        return [
            'low' => (int) (floor((float) $bookings[$skip]->wage_amount / 10) * 10),
            'high' => (int) (ceil((float) $bookings[$count - 1 - $skip]->wage_amount / 10) * 10),
            'count' => $count,
        ];
    }
}
