<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one order is delivered and what it costs (F4, SRS "DeliveryArrangement"). Written once, when the buyer confirms,
 * with the amounts from DeliveryCostService that the buyer saw. Never recalculated afterwards.
 */
class DeliveryArrangement extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'weight_kg' => 'decimal:3',
            'delivery_charge' => 'decimal:2',
            'packaging_charge' => 'decimal:2',
            'platform_charge' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
