<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One worker's place in a worker group (F21). "invited" until the worker accepts, then "active".
 * Declining an invitation, leaving, or being removed deletes the row (rosters already sent keep their own copy).
 */
class WorkerGroupMember extends Model
{
    public const STATUS_INVITED = 'invited';

    public const STATUS_ACTIVE = 'active';

    /** Nothing is mass-assignable: WorkerGroupService sets every column itself. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(WorkerGroup::class, 'worker_group_id');
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'worker_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
