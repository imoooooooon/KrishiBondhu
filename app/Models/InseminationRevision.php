<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The superseded version of a service, retained when a correction is made. */
class InseminationRevision extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'version' => 'integer'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(InseminationRecord::class, 'insemination_record_id');
    }
}
