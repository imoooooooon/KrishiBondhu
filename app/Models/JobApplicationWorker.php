<?php

namespace App\Models;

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

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'worker_id');
    }
}
