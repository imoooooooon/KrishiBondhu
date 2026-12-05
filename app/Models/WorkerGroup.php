<?php

namespace App\Models;

use Database\Factories\WorkerGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A group of agricultural workers led by one worker, the group leader (F21).
 *
 * Consent rule: the leader invites a registered worker by phone number; the worker must ACCEPT before they become an
 * active member. Only active members can be put on a job application's roster, so a leader can never apply for
 * someone who did not agree to be in the group. The leader is not a member row: when applying, the leader chooses
 * whether they will also work (then they are on the roster) or only represent the group.
 */
class WorkerGroup extends Model
{
    /** @use HasFactory<WorkerGroupFactory> */
    use HasFactory;

    /** leader_id is left out on purpose: the leader is always the signed-in user, never a form field. */
    protected $fillable = ['name'];

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    /** Every membership row, invited and active. */
    public function memberships(): HasMany
    {
        return $this->hasMany(WorkerGroupMember::class);
    }

    /** Members who accepted the invitation. Only they can be put on a roster. */
    public function activeMemberships(): HasMany
    {
        return $this->memberships()->where('status', WorkerGroupMember::STATUS_ACTIVE);
    }

    public function isLedBy(?User $user): bool
    {
        return $user !== null && $user->id === $this->leader_id;
    }

    /** The user's membership row in this group (invited or active), or null. */
    public function membershipOf(?User $user): ?WorkerGroupMember
    {
        if ($user === null) {
            return null;
        }

        return $this->relationLoaded('memberships')
            ? $this->memberships->firstWhere('worker_id', $user->id)
            : $this->memberships()->where('worker_id', $user->id)->first();
    }
}
