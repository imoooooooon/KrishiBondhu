<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A complaint about a farm job, or about one booking of that job (F22).
 *
 * Status (only administrators move it, in ComplaintService::respond):
 *   submitted --> under_review --> resolved
 *   submitted ------------------> resolved
 *   under_review --> under_review (an administrator adds another response without changing the status)
 * resolved is final. "Resolved" means an administrator handled the report and explained the outcome; it does not mean
 * the complaint was upheld, and it never changes the booking, the wage or anything else.
 */
class Complaint extends Model
{
    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUSES = [self::STATUS_SUBMITTED, self::STATUS_UNDER_REVIEW, self::STATUS_RESOLVED];

    /** Which status an administrator may choose next, from each status. */
    public const TRANSITIONS = [
        self::STATUS_SUBMITTED => [self::STATUS_UNDER_REVIEW, self::STATUS_RESOLVED],
        self::STATUS_UNDER_REVIEW => [self::STATUS_UNDER_REVIEW, self::STATUS_RESOLVED],
        self::STATUS_RESOLVED => [],
    ];

    public const ROLE_FARMER = 'farmer';

    public const ROLE_WORKER = 'worker';

    public const SUBJECT_MAX = 150;

    public const TEXT_MAX = 5000;

    /** Nothing is mass-assignable: ComplaintService sets every column itself. */
    protected $guarded = ['*'];

    /** Never sent anywhere by accident (there are no JSON endpoints, but just in case). */
    protected $hidden = ['submission_token'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }

    public function complainant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'complainant_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(FarmJob::class, 'farm_job_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** The history, oldest first. */
    public function updates(): HasMany
    {
        return $this->hasMany(ComplaintUpdate::class)->orderBy('id');
    }

    /** Complaints this person wrote. Nobody else's: owning the job or leading a group gives no access. */
    public function scopeWrittenBy(Builder $query, User $user): void
    {
        $query->where('complainant_id', $user->id);
    }

    /**
     * Complaints an administrator may handle: not their own, and not about a job they take part in
     * (as its farmer, an applicant or a worker on an application's roster). Another administrator handles those.
     */
    public function scopeHandleableBy(Builder $query, User $admin): void
    {
        $query->where('complainant_id', '!=', $admin->id)
            ->whereDoesntHave('job', fn (Builder $job) => $job->involving($admin));
    }

    public function isResolved(): bool
    {
        return $this->status === self::STATUS_RESOLVED;
    }

    /** The statuses an administrator can choose now. Empty once resolved. */
    public function nextStatuses(): array
    {
        return self::TRANSITIONS[$this->status] ?? [];
    }

    /** Short public reference, e.g. "CMP-5". */
    public function reference(): string
    {
        return 'CMP-'.$this->id;
    }

    public function statusLabel(): string
    {
        return self::labelFor($this->status);
    }

    public static function labelFor(string $status): string
    {
        return match ($status) {
            self::STATUS_SUBMITTED => __('Submitted'),
            self::STATUS_UNDER_REVIEW => __('Under review'),
            default => __('Resolved'),
        };
    }

    /** Badge tone for the status (the text is always shown too, never colour alone). */
    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_SUBMITTED => 'info',
            self::STATUS_UNDER_REVIEW => 'warning',
            default => 'success',
        };
    }

    public function roleLabel(): string
    {
        return $this->complainant_role === self::ROLE_FARMER ? __('Farmer (job owner)') : __('Worker');
    }

    /** "Job: title" or "Booking BK-7: title", for lists. */
    public function contextLabel(): string
    {
        return $this->booking_id !== null
            ? __('Booking :ref: :title', ['ref' => 'BK-'.$this->booking_id, 'title' => $this->job->title])
            : __('Job: :title', ['title' => $this->job->title]);
    }
}
