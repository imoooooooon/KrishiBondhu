<?php

namespace App\Models;

use Database\Factories\PregnancyRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PregnancyRecord extends Model
{
    /** @use HasFactory<PregnancyRecordFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_NOT_PREGNANT = 'not_pregnant';

    public const STATUS_CALVED = 'calved';

    public const ACTIVE_STATUSES = [self::STATUS_PENDING, self::STATUS_CONFIRMED];

    public const CLOSED_STATUSES = [self::STATUS_NOT_PREGNANT, self::STATUS_CALVED];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'checked_on' => 'date',
            'expected_calving_on' => 'date',
            'next_check_on' => 'date',
            'actual_calving_on' => 'date',
            'version' => 'integer',
        ];
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function isCalved(): bool
    {
        return $this->status === self::STATUS_CALVED;
    }

    /** A status change only; ordinary edits that keep the status are not transitions. */
    public function canTransitionTo(string $status): bool
    {
        return match ($this->status) {
            self::STATUS_PENDING => in_array($status, [self::STATUS_CONFIRMED, self::STATUS_NOT_PREGNANT], true),
            self::STATUS_CONFIRMED => in_array($status, [self::STATUS_CALVED, self::STATUS_NOT_PREGNANT], true),
            default => false,
        };
    }

    public function cattle(): BelongsTo
    {
        return $this->belongsTo(Cattle::class, 'cattle_id');
    }

    public function inseminationRecord(): BelongsTo
    {
        return $this->belongsTo(InseminationRecord::class);
    }

    public function reminders(): MorphMany
    {
        return $this->morphMany(Reminder::class, 'source');
    }
}
