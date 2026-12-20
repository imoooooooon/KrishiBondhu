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

    /** The delivery in words, for the buyer ("I will…") or for the seller who received the order ("The buyer…"). */
    public function label(bool $forBuyer): string
    {
        $labels = $forBuyer ? self::choiceLabels() : [
            'pickup' => __('The buyer collects it'),
            'buyer_arranged' => __('The buyer arranges the transport'),
            'farmer_arranged' => __('You deliver it'),
            'seller_arranged' => __('You deliver it'),
            'third_party' => __('A courier delivers it'),
        ];

        return $labels[$this->method];
    }

    /** @return array{delivery: string, packaging: string, platform: string, total: string} the confirmed amounts */
    public function costs(): array
    {
        return [
            'delivery' => $this->delivery_charge,
            'packaging' => $this->packaging_charge,
            'platform' => $this->platform_charge,
            'total' => $this->total,
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
