<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InseminationRecord extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'cost' => 'decimal:2',
            'breeding_check' => 'array',
            'version' => 'integer',
        ];
    }

    public function cattle(): BelongsTo
    {
        return $this->belongsTo(Cattle::class, 'cattle_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(InseminationRevision::class)->orderBy('version');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }
}
