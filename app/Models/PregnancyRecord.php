<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PregnancyRecord extends Model
{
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

    public function cattle(): BelongsTo
    {
        return $this->belongsTo(Cattle::class, 'cattle_id');
    }

    public function inseminationRecord(): BelongsTo
    {
        return $this->belongsTo(InseminationRecord::class);
    }
}
