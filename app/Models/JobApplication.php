<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An application for a farm job (F21), made by one worker for themselves or by a group leader for a group.
 *
 * Status (who moves it, all enforced in WorkerBookingService):
 *   negotiating --(the other side accepts the pending offer)--> agreed --(job owner confirms, if it fits)--> confirmed
 *   negotiating --(either side counters)--> negotiating (a new pending offer; the old one is "superseded")
 *   negotiating | agreed --(farmer rejects)--> rejected        negotiating | agreed --(applicant withdraws)--> withdrawn
 *   confirmed --(either side cancels the booking before the work date, BookingLifecycleService)--> cancelled
 * Rejected, withdrawn and cancelled are final and free the people on the roster to apply again.
 */
class JobApplication extends Model
{
    public const STATUS_NEGOTIATING = 'negotiating';

    public const STATUS_AGREED = 'agreed';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUS_CANCELLED = 'cancelled'; // its booking was cancelled

    /** Nothing is mass-assignable: WorkerBookingService sets every column itself. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'headcount' => 'integer',
            'ended_at' => 'datetime',
        ];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(FarmJob::class, 'farm_job_id');
    }

    /** The worker who applied, or the group leader who applied for the group. */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(WorkerGroup::class, 'worker_group_id');
    }

    /** The roster copied when applying: the people who will work. */
    public function workers(): HasMany
    {
        return $this->hasMany(JobApplicationWorker::class);
    }

    /** The negotiation history, oldest first. */
    public function offers(): HasMany
    {
        return $this->hasMany(WageOffer::class)->orderBy('id');
    }

    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    /**
     * "Your turn" on the worker side: applications this person sent (alone or as group leader) where the farmer's
     * counteroffer waits for an answer. Jobs that are closed or past are left out: nothing can be answered there.
     */
    public function scopeWaitingForWorker(Builder $query, User $user): void
    {
        $query->where('applicant_id', $user->id)
            ->where('status', self::STATUS_NEGOTIATING)
            ->whereHas('job', fn (Builder $job) => $job->available())
            ->whereHas('offers', fn (Builder $offer) => $offer->where('status', WageOffer::STATUS_PENDING)->where('side', WageOffer::SIDE_FARMER));
    }

    /** "Your turn" on the farmer side: a worker's offer waits for an answer, or an agreed wage waits for confirmation. */
    public function scopeWaitingForFarmer(Builder $query, User $user): void
    {
        $query->whereHas('job', fn (Builder $job) => $job->available()->where('farmer_id', $user->id))
            ->where(fn (Builder $query) => $query->where('status', self::STATUS_AGREED)
                ->orWhere(fn (Builder $query) => $query->where('status', self::STATUS_NEGOTIATING)
                    ->whereHas('offers', fn (Builder $offer) => $offer->where('status', WageOffer::STATUS_PENDING)->where('side', WageOffer::SIDE_WORKER))));
    }

    public function isGroup(): bool
    {
        return $this->group_name !== null;
    }

    /** Can still be withdrawn or rejected: not yet confirmed and not ended. */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_NEGOTIATING, self::STATUS_AGREED], true);
    }

    /**
     * Which side of the negotiation the user is on: "farmer" (owns the job), "worker" (the applicant or group
     * leader), or null. Workers on a group's roster can read the application but do not negotiate.
     */
    public function sideOf(?User $user): ?string
    {
        return match (true) {
            $user === null => null,
            $user->id === $this->job->farmer_id => WageOffer::SIDE_FARMER,
            $user->id === $this->applicant_id => WageOffer::SIDE_WORKER,
            default => null,
        };
    }

    public function isOnRoster(User $user): bool
    {
        return $this->workers()->where('worker_id', $user->id)->exists();
    }

    /** The offer waiting for an answer, or null. Uses the loaded history when there is one. */
    public function pendingOffer(): ?WageOffer
    {
        return $this->relationLoaded('offers')
            ? $this->offers->firstWhere('status', WageOffer::STATUS_PENDING)
            : $this->offers()->where('status', WageOffer::STATUS_PENDING)->first();
    }

    /** The accepted offer (the agreed terms), or null. */
    public function acceptedOffer(): ?WageOffer
    {
        return $this->relationLoaded('offers')
            ? $this->offers->firstWhere('status', WageOffer::STATUS_ACCEPTED)
            : $this->offers()->where('status', WageOffer::STATUS_ACCEPTED)->first();
    }

    /** Short public reference, e.g. "APP-12". */
    public function reference(): string
    {
        return 'APP-'.$this->id;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_NEGOTIATING => __('Negotiating'),
            self::STATUS_AGREED => __('Wage agreed, waiting for the farmer to confirm'),
            self::STATUS_CONFIRMED => __('Booking confirmed'),
            self::STATUS_REJECTED => __('Rejected by the farmer'),
            self::STATUS_CANCELLED => __('Booking cancelled'),
            default => __('Withdrawn'),
        };
    }

    /** Badge tone for the status (text is always shown too, never colour alone). */
    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_NEGOTIATING => 'info',
            self::STATUS_AGREED => 'warning',
            self::STATUS_CONFIRMED => 'success',
            default => 'neutral',
        };
    }
}
