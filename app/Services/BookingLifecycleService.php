<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\JobApplicationWorker;
use App\Models\User;
use App\Models\WageOffer;
use App\Notifications\JobActivity;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What happens to a booking AFTER it is confirmed (F21, issue #119): cancelling it, reporting the work finished and
 * confirming that report. Making the booking is in WorkerBookingService.
 *
 * Same pattern as there: lock the job row first, then the application, then the booking; check everything again on the
 * locked rows; make all the changes or none. The job lock makes a cancellation and a new confirmation for one job happen
 * one after the other, so the freed places are never counted wrongly.
 */
class BookingLifecycleService
{
    /**
     * The farmer or the applicant cancels the whole booking, up to the day before the work date. The places are free
     * again (only "confirmed" bookings are counted) and the workers may apply for this job again (active_slot = NULL).
     */
    public function cancel(User $actor, Booking $booking, string $reason): Booking
    {
        return $this->onLockedBooking($actor, $booking, function (Booking $locked, JobApplication $application) use ($actor, $reason) {
            if (! $locked->canBeCancelled()) {
                $this->fail(__('A booking can be cancelled only until the day before the work date.'));
            }

            $locked->forceFill([
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_by_id' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();

            $application->forceFill([
                'status' => JobApplication::STATUS_CANCELLED,
                'active_slot' => null,
                'ended_by_id' => $actor->id,
                'ended_at' => now(),
            ])->save();
            JobApplicationWorker::query()->where('job_application_id', $application->id)->update(['active_slot' => null]);
            JobActivity::booking($locked, $actor, 'cancelled');
        });
    }

    /**
     * One side says the work is finished, from the work date on. A unit wage also needs the number of units all workers
     * finished together. Until the other side confirms, either side may send the report again with another number:
     * then it is the new reporter's number, and the other side has to confirm it.
     */
    public function reportCompletion(User $actor, Booking $booking, ?string $units): Booking
    {
        return $this->onLockedBooking($actor, $booking, function (Booking $locked) use ($actor, $units) {
            if (! $locked->workHasStarted()) {
                $this->fail(__('The work can be reported finished from the work date on.'));
            }
            if ($locked->needsUnits() && $units === null) {
                throw ValidationException::withMessages(['units_completed' => __('Enter how many units were finished.')]);
            }
            if (! $locked->needsUnits() && $locked->completionReported()) {
                $this->fail(__('The work was already reported finished. Open the booking again.'));
            }

            $locked->forceFill([
                'completion_reported_by_id' => $actor->id,
                'completion_reported_at' => now(),
                'units_completed' => $locked->needsUnits() ? $units : null,
            ])->save();
            JobActivity::booking($locked, $actor, 'reported');
        });
    }

    /**
     * The side that did NOT send the report agrees with it: the booking is completed and the final wage is stored.
     * $seenUnits is the number the person saw on the page. If the report changed meanwhile, nothing is confirmed.
     */
    public function confirmCompletion(User $actor, Booking $booking, ?string $seenUnits): Booking
    {
        return $this->onLockedBooking($actor, $booking, function (Booking $locked) use ($actor, $seenUnits) {
            if (! $locked->completionReported()) {
                $this->fail(__('Nobody has reported this work finished yet.'));
            }
            if ($locked->completion_reported_by_id === $actor->id) {
                $this->fail(__('You sent this report. The other side has to confirm it.'));
            }
            if ($locked->needsUnits() && ! $locked->unitsAre($seenUnits)) {
                $this->fail(__('The number of units was changed. Check it and confirm again.'));
            }

            $locked->forceFill([
                'completed_by_id' => $actor->id,
                'completed_at' => now(),
                'final_wage' => WageOffer::finalTotal((string) $locked->wage_amount, $locked->wage_basis, $locked->task_scope,
                    $locked->headcount, $locked->units_completed),
            ])->save();
            JobActivity::booking($locked, $actor, 'completed');
        });
    }

    /**
     * Lock job → application → booking, refuse anyone who is not a side of the booking, and refuse a booking that is
     * already cancelled or completed. Then run $change in the same transaction.
     *
     * @param  Closure(Booking, JobApplication): void  $change
     */
    private function onLockedBooking(User $actor, Booking $booking, Closure $change): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $change) {
            FarmJob::query()->whereKey($booking->farm_job_id)->lockForUpdate()->firstOrFail();
            $application = JobApplication::query()->whereKey($booking->job_application_id)->lockForUpdate()->firstOrFail();
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->sideOf($actor) === null) {
                throw new AuthorizationException(__('Only the farmer and the applicant can change this booking.'));
            }
            if ($locked->isCancelled()) {
                $this->fail(__('This booking was already cancelled.'));
            }
            if ($locked->isCompleted()) {
                $this->fail(__('This work is already completed.'));
            }

            $change($locked, $application);

            return $locked;
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['booking' => $message]);
    }
}
