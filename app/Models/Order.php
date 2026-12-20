<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One confirmed order (F5, SRS "Order"): one buyer, one seller, one catalog (crops or farm supplies).
 * Spec: docs/features/F5-cart-order-and-stock-management.md.
 *
 *     placed --(buyer cancels)--> cancelled            stock goes back, exactly the ordered amounts
 *     placed --(seller starts processing)--> processing --(seller completes)--> completed     no stock change
 *
 * Stock was already taken when the order was placed. Every change goes through App\Services\OrderService.
 * The source is a cart group, an F2 award or an F3 agreement; an award or agreement becomes one order at most.
 * Fulfilment only: nothing here says the order was paid (F26). What delivery costs is in deliveryArrangement (F4).
 */
class Order extends Model
{
    public const STATUS_PLACED = 'placed';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const CATALOG_CROP = 'crop';

    public const CATALOG_SUPPLY = 'supply';

    public const SOURCE_CART = 'cart';

    public const SOURCE_BULK_AWARD = 'bulk_award';

    public const SOURCE_PRICE_OFFER = 'price_offer';

    /** List filters for both inboxes. */
    public const FILTERS = ['all', 'placed', 'processing', 'completed', 'cancelled'];

    public const PER_PAGE = 12;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'goods_subtotal' => 'decimal:2',
            'available_on' => 'date',
            'placed_at' => 'datetime',
            'processing_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /** F4: the confirmed delivery and costs. Orders placed before F4 have none (goods only). */
    public function deliveryArrangement(): HasOne
    {
        return $this->hasOne(DeliveryArrangement::class);
    }

    /** F26: every attempt to pay online, newest first. At most one of them is paid. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('id');
    }

    /** F26: the attempt where money was taken: the paid one, otherwise one that a person must check. */
    public function settledPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_REVIEW])
            ->orderByRaw('status = ? desc', [Payment::STATUS_PAID])->orderBy('id');
    }

    /** Whether the buyer and the seller see each other's name and phone number (F4): until the order is cancelled. */
    public function sharesContact(): bool
    {
        return $this->status !== self::STATUS_CANCELLED;
    }

    /** The timeline, oldest first. */
    public function events(): HasMany
    {
        return $this->hasMany(OrderStatusEvent::class)->orderBy('sequence');
    }

    public function priceOffer(): BelongsTo
    {
        return $this->belongsTo(PriceOffer::class);
    }

    public function bulkRequestAward(): BelongsTo
    {
        return $this->belongsTo(BulkRequestAward::class, 'bulk_request_award_id', 'bulk_request_id');
    }

    public function scopePurchasedBy(Builder $query, User $buyer): void
    {
        $query->where('buyer_id', $buyer->id);
    }

    /** Received orders of one catalog: crop orders in the farmer area, supply orders in the seller area. */
    public function scopeSoldBy(Builder $query, User $seller, string $catalog): void
    {
        $query->where('seller_id', $seller->id)->where('catalog', $catalog);
    }

    public function scopeStatus(Builder $query, string $filter): void
    {
        $query->when($filter !== 'all', fn (Builder $q) => $q->where('status', $filter));
    }

    /**
     * How much of an item is held by PLACED orders: what a cancellation could still give back. The owner's stock edits
     * must leave room for it (stock + this <= the catalog maximum), and the unit cannot change while it is above zero.
     */
    public static function releasableQuantityFor(CropListing|AgriculturalProduct $item): string
    {
        $sum = OrderItem::query()
            ->where($item instanceof CropListing ? 'crop_listing_id' : 'agricultural_product_id', $item->id)
            ->whereHas('order', fn (Builder $q) => $q->where('status', self::STATUS_PLACED))
            ->sum('quantity');

        return (string) BigDecimal::of((string) ($sum ?: '0'));
    }

    public function isPlaced(): bool
    {
        return $this->status === self::STATUS_PLACED;
    }

    public function isBuyer(?User $user): bool
    {
        return $user !== null && $user->id === $this->buyer_id;
    }

    public function isSeller(?User $user): bool
    {
        return $user !== null && $user->id === $this->seller_id;
    }

    /** The seller's next step, or null when there is none. */
    public function nextSellerStatus(): ?string
    {
        return match ($this->status) {
            self::STATUS_PLACED => self::STATUS_PROCESSING,
            self::STATUS_PROCESSING => self::STATUS_COMPLETED,
            default => null,
        };
    }

    public function reference(): string
    {
        return __('Order #:id', ['id' => CropListing::localiseDigits((string) $this->id)]);
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? $this->status;
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PLACED => __('Placed'),
            self::STATUS_PROCESSING => __('Processing'),
            self::STATUS_COMPLETED => __('Completed'),
            self::STATUS_CANCELLED => __('Cancelled'),
        ];
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_BULK_AWARD => __('From a selected bulk request offer'),
            self::SOURCE_PRICE_OFFER => __('From an agreed bulk price'),
            default => __('From the cart, at the listed price'),
        };
    }

    /** The private order page for this viewer: the buyer's purchase page or the seller's received-order page. */
    public function urlFor(User $viewer): string
    {
        if ($this->isBuyer($viewer)) {
            return route('orders.show', $this);
        }

        return $this->catalog === self::CATALOG_CROP ? route('farmer.orders.show', $this) : route('seller.orders.show', $this);
    }

    public function deliveryLabel(): ?string
    {
        return $this->delivery_method === null ? null : (CropListing::deliveryLabels()[$this->delivery_method] ?? $this->delivery_method);
    }
}
