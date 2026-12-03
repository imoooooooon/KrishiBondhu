<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an order (F5, SRS "OrderItem"): copied name, unit, quantity and price at confirmation, so later
 * edits or repricing of the item never change the order. The item id is kept to give stock back on cancellation.
 */
class OrderItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'line_subtotal' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function cropListing(): BelongsTo
    {
        return $this->belongsTo(CropListing::class)->withTrashed();
    }

    public function agriculturalProduct(): BelongsTo
    {
        return $this->belongsTo(AgriculturalProduct::class)->withTrashed();
    }

    public function unitLabel(): string
    {
        return $this->crop_listing_id !== null
            ? CropListing::unitShortLabel($this->unit_code)
            : AgriculturalProduct::unitShortLabel($this->unit_code);
    }

    public function quantityForDisplay(): string
    {
        return CropListing::localiseDigits(CropListing::trimDecimal((string) $this->quantity));
    }
}
