<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A confirmed booking (F21): the farmer confirmed an application whose wage was agreed.
 * The agreed terms, headcount and work date are COPIED here when confirming, so editing the job's advertised wage
 * later never changes what was agreed. The people booked are the application's roster (job_application_workers).
 * Cancelling is not part of F21; F22 complaints can point at bookings.id.
 */
class Booking extends Model
{
    public const STATUS_CONFIRMED = 'confirmed';

    /** Nothing is mass-assignable: WorkerBookingService sets every column itself. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'headcount' => 'integer',
            'wage_amount' => 'decimal:2',
            'work_date' => 'date',
            'confirmed_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(FarmJob::class, 'farm_job_id');
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'farmer_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function acceptedOffer(): BelongsTo
    {
        return $this->belongsTo(WageOffer::class, 'wage_offer_id');
    }

    /** Bookings the user is part of: as the farmer, as the applicant or group leader, or as a booked worker. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(function (Builder $query) use ($user) {
            $query->where('farmer_id', $user->id)
                ->orWhere('applicant_id', $user->id)
                ->orWhereHas('application.workers', fn (Builder $roster) => $roster->where('worker_id', $user->id));
        });
    }

    /** The farmer, the applicant or group leader, or a booked worker (F21 roster copy). F22 uses this too. */
    public function involves(User $user): bool
    {
        return $user->id === $this->farmer_id
            || $user->id === $this->applicant_id
            || $this->application->workers()->where('worker_id', $user->id)->exists();
    }

    public function termsLabel(): string
    {
        return WageOffer::describeTerms($this->wage_basis, $this->unit_label, $this->task_scope);
    }

    public function estimate(): ?string
    {
        return WageOffer::estimateTotal((string) $this->wage_amount, $this->wage_basis, $this->task_scope, $this->headcount);
    }

    /** Short public reference, e.g. "BK-7". F22 complaints can quote it. */
    public function reference(): string
    {
        return 'BK-'.$this->id;
    }
}
