<?php

namespace App\Services;

use App\Exceptions\CheckoutChangedException;
use App\Models\AgriculturalProduct;
use App\Models\BulkRequestAward;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CropListing;
use App\Models\DeliveryArrangement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusEvent;
use App\Models\PriceOffer;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Review and confirmation (F5 spec §13). A review is built from server data only and kept in the buyer's session
 * under its own token (two tabs = two reviews); it holds no stock and is valid for REVIEW_MINUTES. Confirming turns
 * exactly the reviewed terms into an order, in one transaction:
 *
 *  1. The same review token again returns the order it already made (double tap, lost response).
 *     An F2 award or F3 agreement that already became an order returns that order (one order per source).
 *  2. Lock the buyer's cart (cart orders), then every item row in ONE global order: crop listings before products,
 *     each by id. The owner's edits and cancellations lock the same rows, so nothing changes in between.
 *  3. Re-check on the locked rows: visible, same seller and unit, (cart orders) the same price as reviewed, and
 *     enough stock. Any difference: no order, nothing changed, the buyer reviews again.
 *  4. Write the order, its lines and the "placed" event; subtract each quantity from its item and add 1 to the item's
 *     version (so an owner's form opened before this is refused); remove the bought cart lines.
 *
 * Prices: cart lines use the item's current price (as reviewed). F2 awards and F3 agreements use their saved price and
 * quantity even if the item was repriced since: that was the bargain. Subtotals are exact, rounded once per line.
 *
 * F4: a review also holds the buyer's delivery choice and its costs (DeliveryCostService). It can be confirmed only when
 * the costs are known, and confirming saves exactly those amounts; if they changed meanwhile, the buyer reviews again.
 */
class CheckoutService
{
    public const REVIEW_MINUTES = 15;

    public function __construct(private readonly DeliveryCostService $deliveryCosts) {}

    // ---- Review -----------------------------------------------------------------------------------------------

    /**
     * The review of one seller group in the buyer's cart ($group like "crop-12" = Karim's crops).
     * $method and $district: the delivery the buyer chose, or null when they have not chosen yet.
     * $only: the cart lines the buyer ticked, or null for the whole group. Lines of another group or cart are ignored.
     *
     * @param  list<int>|null  $only
     * @return array<string, mixed>
     */
    public function reviewCartGroup(User $buyer, string $group, ?string $method = null, ?string $district = null, ?array $only = null): array
    {
        $cart = Cart::query()->where('buyer_id', $buyer->id)->first();
        $lines = $cart ? $cart->items()->when($only !== null, fn ($q) => $q->whereKey($only))
            ->with(['cropListing.deliveryOptions', 'agriculturalProduct.deliveryOptions', 'cropListing.farmer:id,name', 'agriculturalProduct.seller:id,name'])
            ->get()->filter(fn (CartItem $l) => $l->groupKey() === $group)->values() : collect();
        if ($lines->isEmpty()) {
            throw (new ModelNotFoundException)->setModel(Cart::class);
        }

        $first = $lines->first();
        $review = $this->newReview(Order::SOURCE_CART, null, $first->catalog(), $first->item()->offerOwnerId(), $cart->version);
        $review['seller_name'] = $first->sellerName();
        foreach ($lines as $line) {
            $item = $line->item();
            $entry = $this->line($item, (string) $line->quantity, $item->offerListedPrice(), $item->offerTitle());
            $entry['cart_item_id'] = $line->id;
            $review['lines'][] = $entry;
            $review['problems'] = [...$review['problems'], ...$this->problems($item, (string) $line->quantity, $review['seller_id'], $item->unit_code)];
        }

        $items = $lines->map(fn (CartItem $l) => $l->item());

        return $this->finish($review, $items, $this->deliveryCosts->commonMethods($items), $method, $district);
    }

    /**
     * The review of an F2 award (bulk_request_id), for the request's buyer only. Its delivery type and area were agreed,
     * so only a missing district can be chosen here.
     */
    public function reviewAward(User $buyer, int $awardId, ?string $district = null): array
    {
        $award = $this->ownAward($buyer, $awardId);
        $lot = $award->bid->listing()->with('deliveryOptions')->first();

        $review = $this->newReview(Order::SOURCE_BULK_AWARD, $award->bulk_request_id, Order::CATALOG_CROP, $award->bid->farmer_id, null);
        $review['lines'][] = $this->line($lot, (string) $award->quantity, (string) $award->agreed_unit_price, $award->crop_name);
        $review['delivery'] = ['method' => $award->delivery_method, 'area' => $award->delivery_area, 'available_on' => $award->available_on->toDateString()];
        $review['problems'] = $this->problems($lot, (string) $award->quantity, $award->bid->farmer_id, $award->unit_code);
        if ($lot && ! $lot->deliveryOptions->contains('method', $award->delivery_method)) {
            $review['problems'][] = __('The farmer no longer offers the agreed delivery (:delivery) for this lot.', ['delivery' => $award->deliveryLabel()]);
        }
        if ($award->bulkRequest->needed_by->toDateString() < CropListing::today()) {
            $review['problems'][] = __('The request’s needed-by date (:date) has passed, so the agreed delivery can no longer be met. Agree a new arrangement with a new request.', ['date' => $award->bulkRequest->neededByForDisplay()]);
        }

        return $this->finish($review, collect([$lot]), [$award->delivery_method], $award->delivery_method, Districts::inText($award->delivery_area) ?? $district);
    }

    /** The review of an F3 agreement, for its buyer only (NegotiationService::acceptedForOrder decides). */
    public function reviewAgreement(User $buyer, int $offerId, ?string $method = null, ?string $district = null): array
    {
        $terms = app(NegotiationService::class)->acceptedForOrder($buyer, $offerId);
        $item = $terms['item_kind'] === PriceOffer::KIND_CROP
            ? CropListing::withTrashed()->find($terms['item_id'])
            : AgriculturalProduct::withTrashed()->find($terms['item_id']);
        $catalog = $terms['item_kind'] === PriceOffer::KIND_CROP ? Order::CATALOG_CROP : Order::CATALOG_SUPPLY;

        $review = $this->newReview(Order::SOURCE_PRICE_OFFER, $offerId, $catalog, $terms['seller_id'], null);
        $review['lines'][] = $this->line($item, $terms['quantity'], $terms['agreed_unit_price'], $terms['item_name'], $terms['unit_code']);
        $review['problems'] = $this->problems($item, $terms['quantity'], $terms['seller_id'], $terms['unit_code']);

        return $this->finish($review, collect([$item]), $this->deliveryCosts->commonMethods([$item]), $method, $district);
    }

    /** The order an F2 award or F3 agreement already became, if any (for the buyer's "View order" link). */
    public function existingOrderFor(string $source, int $sourceId): ?Order
    {
        return Order::query()->where($source === Order::SOURCE_BULK_AWARD ? 'bulk_request_award_id' : 'price_offer_id', $sourceId)->first();
    }

    // ---- Confirmation ----------------------------------------------------------------------------------------

    /**
     * Turn a review into an order. $review is the buyer's saved review for $token, or null when it has expired
     * (then only an order already made with this token can be returned). Returns the order and whether THIS call made it.
     * $address: where to deliver (F4), needed when the farmer, the seller or a courier brings the goods.
     *
     * @return array{0: Order, 1: bool}
     */
    public function confirm(User $buyer, string $token, ?array $review, ?string $address = null): array
    {
        if ($existing = $this->replay($buyer, $token, $review)) {
            return [$existing, false];
        }
        if ($review === null || $review['token'] !== $token || Carbon::parse($review['expires_at'])->isPast()) {
            throw new CheckoutChangedException(null, [__('This review has expired. Check the order again before confirming.')]);
        }
        if ($review['problems'] !== []) {
            throw new CheckoutChangedException($review, $review['problems']);
        }
        if ($review['quote']['costs'] === null) {
            throw new CheckoutChangedException($review, [__('Choose how you will get the goods, so you see the full cost before confirming.')]);
        }
        if ($review['quote']['needs_district'] && blank($address)) {
            throw new CheckoutChangedException($review, [__('Write the full address for the delivery, 10 to 200 characters.')]);
        }

        try {
            $order = DB::transaction(fn () => $this->place($buyer, $review, $address));
        } catch (UniqueConstraintViolationException $e) {
            // Two confirmations raced: the unique token or source key let exactly one in. Return that one.
            if ($winner = $this->replay($buyer, $token, $review)) {
                return [$winner, false];
            }

            throw $e;
        }

        return [$order, true];
    }

    private function place(User $buyer, array $review, ?string $address): Order
    {
        if ($review['source'] === Order::SOURCE_CART) {
            $cart = Cart::query()->where('buyer_id', $buyer->id)->lockForUpdate()->first();
            $this->assertCartUnchanged($cart, $review);
        }

        // Lock every item in the global order: crops first, then products, each by id.
        $locked = [];
        foreach (collect($review['lines'])->sortBy(fn ($l) => ($l['catalog'] === Order::CATALOG_CROP ? '0' : '1').str_pad((string) $l['item_id'], 20, '0', STR_PAD_LEFT)) as $l) {
            $class = $l['catalog'] === Order::CATALOG_CROP ? CropListing::class : AgriculturalProduct::class;
            $locked[$l['catalog'].'-'.$l['item_id']] = $class::withTrashed()->whereKey($l['item_id'])->lockForUpdate()->first();
        }

        $problems = [];
        foreach ($review['lines'] as $l) {
            $item = $locked[$l['catalog'].'-'.$l['item_id']];
            $problems = [...$problems, ...$this->problems($item, $l['quantity'], $review['seller_id'], $l['unit_code'])];
            if ($review['source'] === Order::SOURCE_CART && $item && BigDecimal::of($item->offerListedPrice())->isEqualTo($l['unit_price']) === false) {
                $problems[] = __(':item now costs ৳:price per :unit (you reviewed ৳:old).', ['item' => $l['name'],
                    'price' => PriceOffer::takaForDisplay($item->offerListedPrice()), 'unit' => $item->unitLabel(), 'old' => PriceOffer::takaForDisplay($l['unit_price'])]);
            }
        }
        // F4: the same delivery choice must still be offered, at the same cost (the rates or a seller's district may have changed).
        $quote = $review['quote'];
        if ($problems === [] && (! in_array($quote['method'], $this->deliveryCosts->commonMethods($locked), true)
            || $quote !== $this->quote($review, collect($locked), $quote['options'], $quote['method'], $quote['buyer_district']))) {
            $problems[] = __('The delivery options or costs changed after you reviewed them. Check the new total.');
        }
        if ($problems !== []) {
            throw new CheckoutChangedException($review, $problems);
        }

        $now = now();
        $order = new Order;
        $order->forceFill([
            'buyer_id' => $buyer->id,
            'seller_id' => $review['seller_id'],
            'catalog' => $review['catalog'],
            'source' => $review['source'],
            'bulk_request_award_id' => $review['source'] === Order::SOURCE_BULK_AWARD ? $review['source_id'] : null,
            'price_offer_id' => $review['source'] === Order::SOURCE_PRICE_OFFER ? $review['source_id'] : null,
            'status' => Order::STATUS_PLACED,
            'currency' => 'BDT',
            'goods_subtotal' => $review['goods_subtotal'],
            'delivery_method' => $review['delivery']['method'] ?? null,
            'delivery_area' => $review['delivery']['area'] ?? null,
            'available_on' => $review['delivery']['available_on'] ?? null,
            'version' => 1,
            'confirmation_token' => $review['token'],
            'fingerprint' => $review['fingerprint'],
            'placed_at' => $now,
        ])->save();

        (new DeliveryArrangement)->forceFill([
            'order_id' => $order->id,
            'method' => $quote['method'],
            'seller_district' => $quote['seller_district'],
            'buyer_district' => $quote['buyer_district'],
            'delivery_address' => $quote['needs_district'] ? $address : null, // pickup needs none, so none is kept
            'weight_kg' => $quote['weight_kg'],
            'delivery_charge' => $quote['costs']['delivery'],
            'packaging_charge' => $quote['costs']['packaging'],
            'platform_charge' => $quote['costs']['platform'],
            'total' => $quote['costs']['total'],
        ])->save();

        foreach ($review['lines'] as $l) {
            $item = $locked[$l['catalog'].'-'.$l['item_id']];
            (new OrderItem)->forceFill([
                'order_id' => $order->id,
                'crop_listing_id' => $l['catalog'] === Order::CATALOG_CROP ? $item->id : null,
                'agricultural_product_id' => $l['catalog'] === Order::CATALOG_SUPPLY ? $item->id : null,
                'item_name' => $l['name'],
                'unit_code' => $l['unit_code'],
                'quantity' => $l['quantity'],
                'unit_price' => $l['unit_price'],
                'line_subtotal' => $l['line_subtotal'],
            ])->save();

            // The stock: one subtraction per line, on the locked row, and a new version for the owner's stale-form check.
            OrderService::changeStock($item, BigDecimal::of($l['quantity'])->negated());
        }

        (new OrderStatusEvent)->forceFill(['order_id' => $order->id, 'sequence' => 1, 'status' => Order::STATUS_PLACED, 'actor_id' => $buyer->id])->save();

        if ($review['source'] === Order::SOURCE_CART) {
            $ids = collect($review['lines'])->pluck('cart_item_id')->filter();
            CartItem::query()->where('cart_id', $cart->id)->whereKey($ids)->delete();
            $cart->forceFill(['version' => $cart->version + 1])->save();
        }

        return $order;
    }

    /** An order already made by this review token, or (for bulk sources) from the same award or agreement. */
    private function replay(User $buyer, string $token, ?array $review): ?Order
    {
        $byToken = Order::query()->purchasedBy($buyer)->where('confirmation_token', $token)->first();
        if ($byToken) {
            if ($review !== null && $review['fingerprint'] !== $byToken->fingerprint) {
                throw new CheckoutChangedException(null, [__('This review was already used for :reference with different terms. Nothing new was ordered.', ['reference' => $byToken->reference()])]);
            }

            return $byToken;
        }

        if ($review !== null && $review['source'] !== Order::SOURCE_CART) {
            $bySource = $this->existingOrderFor($review['source'], $review['source_id']);
            if ($bySource && $bySource->isBuyer($buyer)) {
                return $bySource;
            }
        }

        return null;
    }

    /** Every reviewed line must still be in the cart with the same quantity. Lines the buyer did not tick are not touched. */
    private function assertCartUnchanged(?Cart $cart, array $review): void
    {
        $current = $cart ? CartItem::query()->where('cart_id', $cart->id)->whereKey(collect($review['lines'])->pluck('cart_item_id'))->with(['cropListing', 'agriculturalProduct'])->get()
            ->filter(fn (CartItem $l) => $l->catalog() === $review['catalog'] && $l->item()?->offerOwnerId() === $review['seller_id'])
            ->mapWithKeys(fn (CartItem $l) => [$l->id => (string) BigDecimal::of((string) $l->quantity)->strippedOfTrailingZeros()])
            ->sortKeys()->all() : [];
        $reviewed = collect($review['lines'])->mapWithKeys(fn ($l) => [$l['cart_item_id'] => (string) BigDecimal::of($l['quantity'])->strippedOfTrailingZeros()])->sortKeys()->all();

        if ($current !== $reviewed) {
            throw new CheckoutChangedException(null, [__('Your cart changed after you reviewed it (another tab or window). Review the order again.')]);
        }
    }

    // ---- Shared rules --------------------------------------------------------------------------------------------

    /**
     * Why an item cannot be bought in this quantity right now (empty = it can). The same checks run on the review
     * page and, under the row locks, at confirmation.
     *
     * @return list<string>
     */
    public function problems(CropListing|AgriculturalProduct|null $item, string $quantity, int $sellerId, string $unitCode): array
    {
        if ($item === null || ! $item->isOpenForOffers() || $item->offerOwnerId() !== $sellerId) {
            return [__(':item is no longer available.', ['item' => $item?->offerTitle() ?? __('An item')])];
        }
        if ($item->unit_code !== $unitCode) {
            return [__(':item is now sold in a different unit. Review it again.', ['item' => $item->offerTitle()])];
        }
        $stock = BigDecimal::of($item->offerStock());
        if ($stock->isLessThan($quantity)) {
            return [$stock->isZero()
                ? __(':item is sold out.', ['item' => $item->offerTitle()])
                : __(':item: you asked for :wanted :unit, but only :available :unit are available now.', ['item' => $item->offerTitle(),
                    'wanted' => CropListing::localiseDigits(CropListing::trimDecimal($quantity)), 'available' => CropListing::localiseDigits(CropListing::trimDecimal($item->offerStock())),
                    'unit' => $item->unitLabel()])];
        }

        return [];
    }

    private function newReview(string $source, ?int $sourceId, string $catalog, int $sellerId, ?int $cartVersion): array
    {
        return [
            'token' => (string) Str::uuid(), 'source' => $source, 'source_id' => $sourceId, 'catalog' => $catalog,
            'seller_id' => $sellerId, 'cart_version' => $cartVersion, 'lines' => [], 'delivery' => null, 'problems' => [],
            'expires_at' => now()->addMinutes(self::REVIEW_MINUTES)->toIso8601String(),
        ];
    }

    private function line(CropListing|AgriculturalProduct|null $item, string $quantity, string $unitPrice, string $name, ?string $unitCode = null): array
    {
        return [
            'catalog' => $item instanceof AgriculturalProduct ? Order::CATALOG_SUPPLY : Order::CATALOG_CROP,
            'item_id' => $item?->id ?? 0,
            'cart_item_id' => null,
            'name' => $name,
            'unit_code' => $unitCode ?? $item?->unit_code ?? '',
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_subtotal' => (string) BigDecimal::of($quantity)->multipliedBy($unitPrice)->toScale(2, RoundingMode::HalfUp),
        ];
    }

    /** The delivery choice and costs of a review (DeliveryCostService::quote), from the items' current districts. */
    private function quote(array $review, Collection $items, array $options, ?string $method, ?string $district): array
    {
        return $this->deliveryCosts->quote($review['lines'], $review['goods_subtotal'], $options,
            $items->map(fn ($item) => $item?->district)->values()->all(), $method, $district);
    }

    /**
     * Totals, the delivery costs and the fingerprint of the terms (what the buyer agrees to when confirming).
     *
     * @param  Collection<int, CropListing|AgriculturalProduct|null>  $items
     * @param  list<string>  $options
     */
    private function finish(array $review, Collection $items, array $options, ?string $method, ?string $district): array
    {
        if ($options === [] && $review['problems'] === []) {
            $review['problems'][] = __('These items have no delivery type in common. Remove one from the cart and order it separately.');
        }
        foreach ($review['lines'] as $l) {
            if (BigDecimal::of($l['line_subtotal'])->isZero()) {
                $review['problems'][] = __(':item comes to less than one poisha. Increase the quantity.', ['item' => $l['name']]);
            }
        }
        $review['goods_subtotal'] = (string) collect($review['lines'])
            ->reduce(fn (BigDecimal $sum, $l) => $sum->plus($l['line_subtotal']), BigDecimal::of('0'))->toScale(2);
        $review['quote'] = $this->quote($review, $items, $options, $method, $district);
        $terms = [$review['source'], $review['source_id'], $review['catalog'], $review['seller_id'], $review['delivery'], $review['quote'],
            collect($review['lines'])->map(fn ($l) => [$l['catalog'], $l['item_id'], $l['unit_code'],
                (string) BigDecimal::of($l['quantity'])->strippedOfTrailingZeros(), (string) BigDecimal::of($l['unit_price'])->toScale(2)])->all()];
        $review['fingerprint'] = hash('sha256', json_encode($terms));

        return $review;
    }

    private function ownAward(User $buyer, int $awardId): BulkRequestAward
    {
        return BulkRequestAward::query()->whereKey($awardId)
            ->whereHas('bulkRequest', fn ($q) => $q->where('buyer_id', $buyer->id))
            ->with(['bulkRequest', 'bid'])->firstOrFail();
    }
}
