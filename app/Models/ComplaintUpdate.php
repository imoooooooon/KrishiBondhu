<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a complaint's history (F22): the submission, an administrator's response, or a status change.
 * Append-only: ComplaintService only ever inserts these rows, and there is no route that edits or deletes them.
 */
class ComplaintUpdate extends Model
{
    public const UPDATED_AT = null; // never updated after it is written

    /** Nothing is mass-assignable: ComplaintService sets every column itself. */
    protected $guarded = ['*'];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function isSubmission(): bool
    {
        return $this->from_status === null;
    }

    public function changedStatus(): bool
    {
        return $this->from_status !== null && $this->from_status !== $this->to_status;
    }
}
