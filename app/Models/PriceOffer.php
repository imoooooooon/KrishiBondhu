<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One bulk price negotiation (F3, SRS "PriceOffer"): a buyer and the owner of ONE item, a crop listing (F1) or a
 * farm-supply product (F25). Spec: docs/features/F3-limited-bulk-price-negotiation.md.
 *
 * Fixed when the buyer opens it: item, buyer, seller, quantity, unit, currency, listed price, terms revision.
 * Only the price per unit moves. The two sides take turns:
 *
 *     waiting_seller --(seller counters)--> waiting_buyer --(buyer counters)--> waiting_seller ...
 *     either waiting state --(the person whose turn it is accepts)--> agreed     (the agreement)
 *                          --(the person whose turn it is declines)--> declined
 *                          --(the last proposer withdraws)--> withdrawn
 *                          --(the item's terms changed, it was hidden or stock ran short)--> unavailable
 *
 * Every write goes through App\Services\NegotiationService (row locks, version check, form tokens).
 * Parties are account IDs: someone who is a farmer AND a buyer can sell on one thread and buy on another.
 * The seller's private lowest price is never stored here.
 */
class PriceOffer extends Model
{
    public const STATUS_WAITING_SELLER = 'waiting_seller';

    public const STATUS_WAITING_BUYER = 'waiting_buyer';

    public const STATUS_AGREED = 'agreed';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUS_UNAVAILABLE = 'unavailable';

    public const OPEN_STATUSES = [self::STATUS_WAITING_SELLER, self::STATUS_WAITING_BUYER];

    public const KIND_CROP = 'crop';

    public const KIND_SUPPLY = 'supply';

    /** Inbox filters: everything, threads waiting for me, finished threads. */
    public const FILTERS = ['all', 'your-turn', 'completed'];

    public const PER_PAGE = 12;

    /** Timeline entries per page on the thread page. Threads are short; this only bounds a very long one. */
    public const EVENTS_PER_PAGE = 20;

    /** Nothing here is typed by a person: NegotiationService sets every column. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'listed_unit_price' => 'decimal:2',
            'current_unit_price' => 'decimal:2',
            'agreed_unit_price' => 'decimal:2',
            'agreed_at' => 'datetime',
            'closed_at' => 'datetime',
            'open_slot' => 'integer',
            'version' => 'integer',
            'terms_revision' => 'integer',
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

    /** Removed listings still resolve, so an old thread can still say what it was about. */
    public function cropListing(): BelongsTo
    {
        return $this->belongsTo(CropListing::class)->withTrashed();
    }

    public function agriculturalProduct(): BelongsTo
    {
        return $this->belongsTo(AgriculturalProduct::class)->withTrashed();
    }

    /** F5: the order this agreement became, if any (at most one: a unique key on orders.price_offer_id). */
    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    /** The timeline, oldest first. */
    public function events(): HasMany
    {
        return $this->hasMany(PriceOfferEvent::class)->orderBy('sequence');
    }

    /** Threads where this account is the buyer OR the seller (grouped, so later filters apply to both sides). */
    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id));
    }

    /** Waiting for THIS account's answer: the seller when waiting_seller, the buyer when waiting_buyer. */
    public function scopeTurnOf(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where('status', self::STATUS_WAITING_SELLER)->where('seller_id', $user->id))
            ->orWhere(fn (Builder $q) => $q->where('status', self::STATUS_WAITING_BUYER)->where('buyer_id', $user->id)));
    }

    public function scopeFinished(Builder $query): void
    {
        $query->whereNotIn('status', self::OPEN_STATUSES);
    }

    /** This buyer's open thread on this item, if any (at most one: a unique key on open_slot guarantees it). */
    public static function openFor(User $buyer, CropListing|AgriculturalProduct $item): ?self
    {
        return static::query()
            ->where('buyer_id', $buyer->id)
            ->where($item instanceof CropListing ? 'crop_listing_id' : 'agricultural_product_id', $item->id)
            ->whereNotNull('open_slot')
            ->first();
    }

    /**
     * For the public item pages: the viewer's open thread on this item, only while it can still be answered.
     * The page then links to it instead of showing the offer form. Guests and owners get null.
     */
    public static function stillOpenFor(?User $viewer, CropListing|AgriculturalProduct $item): ?self
    {
        if ($viewer === null || $viewer->id === $item->offerOwnerId() || ! $item->acceptsBulkOffers()) {
            return null;
        }

        $offer = static::openFor($viewer, $item);
        $offer?->setRelation($item instanceof CropListing ? 'cropListing' : 'agriculturalProduct', $item);

        return $offer?->termsStillValid() ? $offer : null;
    }

    /** The item: a crop listing or a farm-supply product (possibly removed). */
    public function item(): CropListing|AgriculturalProduct|null
    {
        return $this->crop_listing_id !== null ? $this->cropListing : $this->agriculturalProduct;
    }

    public function itemKind(): string
    {
        return $this->crop_listing_id !== null ? self::KIND_CROP : self::KIND_SUPPLY;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isParticipant(?User $user): bool
    {
        return $user !== null && ($user->id === $this->buyer_id || $user->id === $this->seller_id);
    }

    public function isBuyer(?User $user): bool
    {
        return $user !== null && $user->id === $this->buyer_id;
    }

    /** Whose answer the latest proposal waits for. Null when finished. */
    public function recipientId(): ?int
    {
        return match ($this->status) {
            self::STATUS_WAITING_SELLER => $this->seller_id,
            self::STATUS_WAITING_BUYER => $this->buyer_id,
            default => null,
        };
    }

    /** Who made the latest (still open) proposal, so may withdraw it. Null when finished. */
    public function lastProposerId(): ?int
    {
        return match ($this->status) {
            self::STATUS_WAITING_SELLER => $this->buyer_id,
            self::STATUS_WAITING_BUYER => $this->seller_id,
            default => null,
        };
    }

    public function isTurnOf(?User $user): bool
    {
        return $user !== null && $this->recipientId() === $user->id;
    }

    /**
     * Read-only check for the pages (a GET never changes data): can the open proposal still be accepted on the
     * item as it is now? The item must exist, be visible, have the same terms revision and enough stock.
     * NegotiationService makes the same check under a row lock before every accept or counter.
     */
    public function termsStillValid(): bool
    {
        $item = $this->item();

        return $item !== null
            && $item->isOpenForOffers()
            && $item->terms_revision === $this->terms_revision
            && BigDecimal::of($item->offerStock())->isGreaterThanOrEqualTo((string) $this->quantity);
    }

    /** What the pages show: the saved status, or "unavailable" for an open thread whose item terms changed. */
    public function effectiveStatus(): string
    {
        return $this->isOpen() && ! $this->termsStillValid() ? self::STATUS_UNAVAILABLE : $this->status;
    }

    /**
     * Goods subtotal for the fixed quantity at a price per unit: exact decimal maths, rounded once to the poisha
     * (2 places, half up) after multiplying. 50.125 kg × ৳37.25 = 1867.15625 → "1867.16". No delivery or fees.
     */
    public function subtotalAt(string $unitPrice): string
    {
        return (string) BigDecimal::of((string) $this->quantity)->multipliedBy($unitPrice)->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * Taka for sentences, grouped like <x-ui.price> (lakh style): "3700.00" -> "3,700", "1867.16" -> "1,867.16",
     * "125000" -> "1,25,000". Works on the exact decimal string; Bangla digits on Bangla pages.
     */
    public static function takaForDisplay(string $amount): string
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $fraction = rtrim($fraction, '0') === '' ? '' : '.'.str_pad(substr($fraction, 0, 2), 2, '0');
        $lastThree = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = ($rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).',' : '').$lastThree;

        return CropListing::localiseDigits($grouped.$fraction);
    }

    public function reference(): string
    {
        return __('Negotiation #:id', ['id' => CropListing::localiseDigits((string) $this->id)]);
    }

    public function unitLabel(): string
    {
        return $this->itemKind() === self::KIND_CROP
            ? CropListing::unitShortLabel($this->unit_code)
            : AgriculturalProduct::unitShortLabel($this->unit_code);
    }

    public function quantityForDisplay(): string
    {
        return CropListing::localiseDigits(CropListing::trimDecimal((string) $this->quantity));
    }

    /** The other side, described by role only (names and phones are not shared, like F1 and F2). */
    public function counterpartLabel(User $viewer): string
    {
        if ($this->isBuyer($viewer)) {
            return $this->itemKind() === self::KIND_CROP ? __('the farmer') : __('the seller');
        }

        return __('the buyer');
    }

    /** One short status line for lists and the thread header, from the viewer's side. */
    public function statusLabel(User $viewer): string
    {
        return match ($this->effectiveStatus()) {
            self::STATUS_AGREED => __('Agreed'),
            self::STATUS_DECLINED => __('Declined'),
            self::STATUS_WITHDRAWN => __('Withdrawn'),
            self::STATUS_UNAVAILABLE => __('Unavailable'),
            default => $this->isTurnOf($viewer)
                ? __('Your turn')
                : __('Waiting for :party', ['party' => $this->counterpartLabel($viewer)]),
        };
    }

    /** "4 Dec 2026, 3:15 pm" in Bangladesh time (stored in UTC), Bangla digits on Bangla pages. */
    public static function timestampForDisplay(?DateTimeInterface $time): ?string
    {
        return $time === null ? null : CropListing::localiseDigits(
            Carbon::instance($time)->timezone(CropListing::TIMEZONE)->translatedFormat('j M Y, g:i a'));
    }
}
