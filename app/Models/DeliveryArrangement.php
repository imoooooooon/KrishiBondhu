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

    /** @return array<string, string> code => what the buyer chooses at checkout, in the buyer's words */
    public static function choiceLabels(): array
    {
        return [
            'pickup' => __('I will collect it myself'),
            'buyer_arranged' => __('I will arrange my own transport'),
            'farmer_arranged' => __('The farmer delivers it'),
            'seller_arranged' => __('The seller delivers it'),
            'third_party' => __('A courier delivers it'),
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
