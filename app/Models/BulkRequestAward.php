<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The buyer's selection on a bulk request (F2): one row per request, never changed afterwards.
 * It copies the agreed terms on purpose, so F5 (orders) can later turn exactly these terms into an order,
 * even if the farmer edits or removes the crop listing. Selecting does NOT reserve stock or create an order.
 * Created only by BulkRequestService::accept().
 */
class BulkRequestAward extends Model
{
    protected $primaryKey = 'bulk_request_id';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'agreed_unit_price' => 'decimal:2',
            'available_on' => 'date',
            'selected_at' => 'datetime',
        ];
    }

    public function bulkRequest(): BelongsTo
    {
        return $this->belongsTo(BulkRequest::class);
    }

    public function bid(): BelongsTo
    {
        return $this->belongsTo(Bid::class);
    }

    public function unitLabel(): string
    {
        return CropListing::unitShortLabel($this->unit_code);
    }

    public function quantityForDisplay(): string
    {
        return CropListing::localiseDigits(CropListing::trimDecimal((string) $this->quantity));
    }

    public function deliveryLabel(): string
    {
        return CropListing::deliveryLabels()[$this->delivery_method] ?? $this->delivery_method;
    }

    /** quantity × agreed price, exact, rounded to the poisha after multiplying (same rule as BulkRequest::subtotalAt). */
    public function subtotal(): string
    {
        return (string) BigDecimal::of((string) $this->quantity)
            ->multipliedBy((string) $this->agreed_unit_price)
            ->toScale(2, RoundingMode::HALF_UP);
    }
}
