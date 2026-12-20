<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person on an application's roster (F21). Copied when the application is made and never changed after,
 * so later group edits cannot change a booking's headcount. farm_job_id and active_slot are copies that let a
 * unique key stop the same person from being in two live applications for one job.
 */
class JobApplicationWorker extends Model
{
    /** Nothing is mass-assignable: WorkerBookingService sets every column itself. */
    protected $guarded = ['*'];

    /**
     * Which of these workers already have a confirmed booking on this date, on any job (one row per worker).
     * A job has one work date and no hours, so a booking takes the worker's whole day.
     *
     * @param  list<int>  $workerIds
     * @return Collection<int, self>
     */
    public static function alreadyBookedOn(array $workerIds, string $date): Collection
    {
        return self::query()->with('worker')
            ->whereIn('worker_id', $workerIds)
            ->whereHas('application.booking', fn (Builder $booking) => $booking
                ->where('status', Booking::STATUS_CONFIRMED)->where('work_date', $date))
            ->get()->unique('worker_id')->values();
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'worker_id');
    }
}
