<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One wage proposal in an application's negotiation (F21). Rows are never edited into a different offer:
 * a counteroffer is a NEW row and the old one becomes "superseded", so the whole history stays readable.
 *
 * Wage meaning (also used by Booking):
 *  - daily: taka per worker per day. A farm job has one work date (F20), so the work is one day.
 *  - task:  a fixed amount for the task described in the job; task_scope says if it is per worker or for the whole group.
 *  - unit:  taka per worker per unit completed (bag, maund ...). The number of units is not known in advance,
 *           so no total is shown before the work is reported finished.
 *
 * An offer can be accepted for 48 hours. "Expired" is worked out from created_at, not stored, until a new offer
 * replaces it. After that the turn goes back to its author, who may send a new one; the other side may still counter.
 */
class WageOffer extends Model
{
    public const SIDE_FARMER = 'farmer';

    public const SIDE_WORKER = 'worker';

    public const STATUS_PENDING = 'pending';       // waiting for the other side's answer

    public const STATUS_ACCEPTED = 'accepted';     // the other side agreed: these are the agreed terms

    public const STATUS_SUPERSEDED = 'superseded'; // the other side answered with a counteroffer

    public const STATUS_REJECTED = 'rejected';     // the other side ended the application while this was pending

    public const STATUS_WITHDRAWN = 'withdrawn';   // its own author ended the application while this was pending

    public const STATUS_EXPIRED = 'expired';       // nobody answered in time, and a new offer replaced it

    /** How long the other side can accept an offer. */
    public const VALID_HOURS = 48;

    public const SCOPE_PER_WORKER = 'per_worker';

    public const SCOPE_WHOLE_GROUP = 'whole_group';

    public const TASK_SCOPES = [self::SCOPE_PER_WORKER, self::SCOPE_WHOLE_GROUP];

    /** Nothing is mass-assignable: WorkerBookingService sets every column itself. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'responded_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_id');
    }

    /** Who accepted, countered, rejected or withdrew it (null while pending). */
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by_id');
    }

    public function expiresAt(): Carbon
    {
        return $this->created_at->copy()->addHours(self::VALID_HOURS);
    }

    /** Still pending, but too old to accept. */
    public function isExpired(): bool
    {
        return $this->status === self::STATUS_PENDING && $this->expiresAt()->isPast();
    }

    /** Pending offers this side has to act on: a fresh offer from the other side, or its own offer that expired. */
    public function scopeWaitingFor(Builder $query, string $side): void
    {
        $oldest = now()->subHours(self::VALID_HOURS);

        $query->where('status', self::STATUS_PENDING)->where(
            fn (Builder $query) => $query
                ->where(fn (Builder $fresh) => $fresh->where('side', '!=', $side)->where('created_at', '>=', $oldest))
                ->orWhere(fn (Builder $expired) => $expired->where('side', $side)->where('created_at', '<', $oldest))
        );
    }

    /** The words after the amount, e.g. "per worker per day". */
    public function termsLabel(): string
    {
        return self::describeTerms($this->wage_basis, $this->unit_label, $this->task_scope);
    }

    /** Estimated total for the whole application, or null when it cannot be known (unit wages). */
    public function estimate(int $headcount): ?string
    {
        return self::estimateTotal((string) $this->amount, $this->wage_basis, $this->task_scope, $headcount);
    }

    public static function describeTerms(string $basis, ?string $unit, ?string $scope): string
    {
        return match ($basis) {
            'daily' => __('per worker per day'),
            'task' => $scope === self::SCOPE_WHOLE_GROUP ? __('for the whole group, for the task') : __('per worker for the described task'),
            default => __('per worker per :unit', ['unit' => $unit]),
        };
    }

    /**
     * daily: amount × workers × 1 day. task per worker: amount × workers. task whole group: amount.
     * unit: null, because the number of units is only known after the work. Decimal maths, never floats.
     */
    public static function estimateTotal(string $amount, string $basis, ?string $scope, int $headcount): ?string
    {
        $amount = BigDecimal::of($amount);

        return match (true) {
            $basis === 'daily' => (string) $amount->multipliedBy($headcount)->toScale(2),
            $basis === 'task' && $scope === self::SCOPE_WHOLE_GROUP => (string) $amount->toScale(2),
            $basis === 'task' => (string) $amount->multipliedBy($headcount)->toScale(2),
            default => null,
        };
    }

    /**
     * The total after the work. Same as the estimate, except a unit wage: amount × the units ALL workers finished
     * together (each worker earns the amount for every unit they finish). Null while the units are unknown.
     */
    public static function finalTotal(string $amount, string $basis, ?string $scope, int $headcount, ?string $units): ?string
    {
        if ($basis !== 'unit') {
            return self::estimateTotal($amount, $basis, $scope, $headcount);
        }

        return $units === null ? null : (string) BigDecimal::of($amount)->multipliedBy($units)->toScale(2, RoundingMode::HalfUp);
    }

    /** @return array<string, string> value => label, for the task scope choice */
    public static function taskScopeLabels(): array
    {
        return [
            self::SCOPE_PER_WORKER => __('Each worker gets this amount'),
            self::SCOPE_WHOLE_GROUP => __('This amount is for the whole group'),
        ];
    }

    public function statusLabel(): string
    {
        return match ($this->isExpired() ? self::STATUS_EXPIRED : $this->status) {
            self::STATUS_EXPIRED => __('Expired'),
            self::STATUS_PENDING => __('Waiting for an answer'),
            self::STATUS_ACCEPTED => __('Accepted'),
            self::STATUS_SUPERSEDED => __('Countered'),
            self::STATUS_REJECTED => __('Rejected'),
            default => __('Withdrawn'),
        };
    }
}
