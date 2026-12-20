<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A confirmed booking (F21): the farmer confirmed an application whose wage was agreed.
 * The agreed terms, headcount and work date are COPIED here when confirming, so editing the job's advertised wage
 * later never changes what was agreed. The people booked are the application's roster (job_application_workers).
 *
 * After that (BookingLifecycleService): either side may cancel until the day before the work date, or, from the work
 * date on, one side reports the work finished and the other confirms. A completed booking keeps status "confirmed",
 * because its places stay taken and its workers stay booked that day; completed_at says it is done.
 * Rows are never deleted: F22 complaints point at bookings.id.
 */
class Booking extends Model
{
    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CANCELLED = 'cancelled';

    /** Nothing is mass-assignable: WorkerBookingService sets every column itself. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'headcount' => 'integer',
            'wage_amount' => 'decimal:2',
            'work_date' => 'date',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completion_reported_at' => 'datetime',
            'units_completed' => 'decimal:2',
            'completed_at' => 'datetime',
            'final_wage' => 'decimal:2',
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

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    public function completionReporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completion_reported_by_id');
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

    /** "farmer", "worker" (the applicant or group leader) or null. A worker who is only on the roster reads, never changes. */
    public function sideOf(User $user): ?string
    {
        return match ($user->id) {
            $this->farmer_id => WageOffer::SIDE_FARMER,
            $this->applicant_id => WageOffer::SIDE_WORKER,
            default => null,
        };
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    /** One side said the work is finished; the other side has not confirmed it yet, or has (isCompleted). */
    public function completionReported(): bool
    {
        return $this->completion_reported_at !== null;
    }

    /** It is the work date or later (Bangladesh date). */
    public function workHasStarted(): bool
    {
        return $this->work_date->toDateString() <= FarmJob::today();
    }

    /** Until the day before the work date. On the day itself the work may have begun: use a complaint (F22) instead. */
    public function canBeCancelled(): bool
    {
        return ! $this->isCancelled() && ! $this->workHasStarted();
    }

    /** Confirmed, the work date has come, and the two sides have not agreed yet that the work is finished. */
    public function awaitsCompletion(): bool
    {
        return ! $this->isCancelled() && ! $this->isCompleted() && $this->workHasStarted();
    }

    /** A unit wage has no total until somebody says how many units were finished. */
    public function needsUnits(): bool
    {
        return $this->wage_basis === 'unit';
    }

    /** The reported units with their name, e.g. "42.50 bag". Zeros after the point are dropped: "12 bag". */
    public function unitsLabel(): string
    {
        return rtrim(rtrim((string) $this->units_completed, '0'), '.').' '.$this->unit_label;
    }

    /** Is this the reported number? Compared as decimals, so "12" equals "12.00". */
    public function unitsAre(?string $units): bool
    {
        return $units !== null && BigDecimal::of($units)->isEqualTo((string) $this->units_completed);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isCancelled() => __('Cancelled'),
            $this->isCompleted() => __('Completed'),
            $this->completionReported() => __('Finished, waiting for confirmation'),
            default => __('Confirmed'),
        };
    }

    /** Badge tone for the status (text is always shown too, never colour alone). */
    public function statusTone(): string
    {
        return match (true) {
            $this->isCancelled() => 'neutral',
            ! $this->isCompleted() && $this->completionReported() => 'warning',
            default => 'success',
        };
    }

    /** What the reported units are worth: shown before confirming, and stored as final_wage afterwards. */
    public function reportedTotal(): ?string
    {
        return WageOffer::finalTotal((string) $this->wage_amount, $this->wage_basis, $this->task_scope, $this->headcount, $this->units_completed);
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
