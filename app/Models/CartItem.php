<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line in a cart (F5): a crop listing (F1) OR a farm-supply product (F25), and the quantity wanted in the item's
 * own unit. Price, seller and stock are always read from the item itself, never stored here.
 */
class CartItem extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /** Removed items still resolve, so the cart can say "no longer available" instead of losing the line silently. */
    public function cropListing(): BelongsTo
    {
        return $this->belongsTo(CropListing::class)->withTrashed();
    }

    public function agriculturalProduct(): BelongsTo
    {
        return $this->belongsTo(AgriculturalProduct::class)->withTrashed();
    }

    public function item(): CropListing|AgriculturalProduct|null
    {
        return $this->crop_listing_id !== null ? $this->cropListing : $this->agriculturalProduct;
    }

    public function catalog(): string
    {
        return $this->crop_listing_id !== null ? Order::CATALOG_CROP : Order::CATALOG_SUPPLY;
    }

    /** The seller group this line belongs to: "crop-12" or "supply-12" (one order per group). */
    public function groupKey(): string
    {
        return $this->catalog().'-'.$this->item()?->offerOwnerId();
    }

    /** The farmer's or seller's name: the header of this line's group in the cart (F4, issue #108). Never the phone number. */
    public function sellerName(): string
    {
        $item = $this->item();

        return (string) ($item instanceof CropListing ? $item->farmer?->name : $item?->seller?->name);
    }

    /** The item can be bought now: published, not removed, and enough stock for this line. */
    public function isAvailable(): bool
    {
        $item = $this->item();

        return $item !== null && $item->isOpenForOffers()
            && BigDecimal::of($item->offerStock())->isGreaterThanOrEqualTo((string) $this->quantity);
    }

    /** quantity × the item's CURRENT price, rounded once to the poisha. */
    public function lineSubtotal(): string
    {
        return (string) BigDecimal::of((string) $this->quantity)
            ->multipliedBy($this->item()->offerListedPrice())->toScale(2, RoundingMode::HalfUp);
    }

    public function unitLabel(): string
    {
        return $this->item()->unitLabel();
    }

    public function quantityForDisplay(): string
    {
        return CropListing::localiseDigits(CropListing::trimDecimal((string) $this->quantity));
    }
}
