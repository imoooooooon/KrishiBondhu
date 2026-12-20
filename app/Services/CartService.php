<?php

namespace App\Services;

use App\Models\AgriculturalProduct;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CropListing;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The buyer's cart (F5 spec §13 "Cart writes"). A cart holds NO stock: adding, changing or removing a line never
 * touches an item's quantity. Stock is checked here only as early feedback; the real check is at confirmation.
 *
 * Every write locks the buyer's cart row (SELECT … FOR UPDATE), so two tabs take turns, and adds 1 to its version.
 */
class CartService
{
    /** The buyer's cart, created on first use. */
    public function cartFor(User $buyer): Cart
    {
        $cart = Cart::query()->where('buyer_id', $buyer->id)->first();
        if ($cart) {
            return $cart;
        }

        try {
            $cart = new Cart;
            $cart->forceFill(['buyer_id' => $buyer->id, 'version' => 1])->save();

            return $cart;
        } catch (UniqueConstraintViolationException) {
            return Cart::query()->where('buyer_id', $buyer->id)->firstOrFail(); // two first writes raced
        }
    }

    /** How many different items are in the buyer's cart (2 kg of potatoes is one item). Creates no cart. */
    public function itemCount(User $buyer): int
    {
        return CartItem::query()->whereHas('cart', fn ($q) => $q->where('buyer_id', $buyer->id))->count();
    }

    /**
     * Add a quantity of an item. Adding the same item again increases its line. $addToken is the form's own token:
     * the same form sent twice (double tap, retry) adds once. Returns the line.
     */
    public function add(User $buyer, CropListing|AgriculturalProduct $item, string $quantity, string $addToken): CartItem
    {
        if ($buyer->id === $item->offerOwnerId()) {
            throw new AuthorizationException(__('You cannot buy your own item.'));
        }

        $cart = $this->cartFor($buyer);

        return DB::transaction(function () use ($cart, $item, $quantity, $addToken) {
            $locked = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();
            $column = $item instanceof CropListing ? 'crop_listing_id' : 'agricultural_product_id';
            $line = CartItem::query()->where('cart_id', $locked->id)->where($column, $item->id)->first();

            if ($line && $line->add_token === $addToken) {
                return $line; // this exact form was already added
            }
            if (! $line && $locked->items()->count() >= Cart::MAX_LINES) {
                throw ValidationException::withMessages(['cart_quantity' => __('Your cart is full (:max items). Order or remove something first.', ['max' => Cart::MAX_LINES])]);
            }

            $total = BigDecimal::of($quantity)->plus($line ? (string) $line->quantity : '0');
            $this->assertQuantityFits($item, (string) $total, 'cart_quantity');

            $line ??= new CartItem;
            $line->forceFill(['cart_id' => $locked->id, $column => $item->id, 'quantity' => (string) $total, 'add_token' => $addToken])->save();
            $this->touch($locked);

            return $line;
        });
    }

    /** Set a line to an absolute quantity. $cartVersion is the version the cart page was opened with. */
    public function update(User $buyer, CartItem $line, string $quantity, int $cartVersion): CartItem
    {
        return DB::transaction(function () use ($buyer, $line, $quantity, $cartVersion) {
            [$cart, $locked] = $this->lockOwnLine($buyer, $line, $cartVersion);
            $this->assertQuantityFits($locked->item(), $quantity, 'quantity');

            $locked->forceFill(['quantity' => $quantity])->save();
            $this->touch($cart);

            return $locked;
        });
    }

    public function remove(User $buyer, CartItem $line, int $cartVersion): void
    {
        DB::transaction(function () use ($buyer, $line, $cartVersion) {
            [$cart, $locked] = $this->lockOwnLine($buyer, $line, $cartVersion);
            $locked->delete();
            $this->touch($cart);
        });
    }

    /**
     * Whole units for counted items, and no more than the stock right now (feedback only: stock is not held).
     * An item that is hidden or removed cannot be added or increased.
     */
    public function assertQuantityFits(CropListing|AgriculturalProduct|null $item, string $quantity, string $field): void
    {
        if ($item === null || ! $item->isOpenForOffers()) {
            throw ValidationException::withMessages([$field => __('This item is no longer available.')]);
        }
        $qty = BigDecimal::of($quantity);
        if ($item->isCountedUnit() && ! $qty->getFractionalPart()->isZero()) {
            throw ValidationException::withMessages([$field => __('This item is counted in whole :unit. Remove the decimal part.', ['unit' => $item->unitLabel()])]);
        }
        if ($qty->isGreaterThan($item->offerStock())) {
            throw ValidationException::withMessages([$field => BigDecimal::of($item->offerStock())->isZero()
                ? __('This item is sold out.')
                : __('Only :quantity :unit are available.', ['quantity' => CropListing::localiseDigits(CropListing::trimDecimal($item->offerStock())), 'unit' => $item->unitLabel()])]);
        }
    }

    /**
     * Lock the buyer's cart, then the line. Someone else's line is "not found". A page opened before another change
     * to the cart (another tab) is refused, so the buyer never changes a cart they have not seen.
     *
     * @return array{0: Cart, 1: CartItem}
     */
    private function lockOwnLine(User $buyer, CartItem $line, int $cartVersion): array
    {
        $cart = Cart::query()->where('buyer_id', $buyer->id)->lockForUpdate()->first();
        $locked = $cart ? CartItem::query()->whereKey($line->id)->where('cart_id', $cart->id)->first() : null;
        if (! $locked) {
            throw (new ModelNotFoundException)->setModel(CartItem::class, [$line->id]);
        }
        if ($cart->version !== $cartVersion) {
            throw ValidationException::withMessages(['cart' => __('Your cart changed in another tab or window. Check it below and try again.')]);
        }

        return [$cart, $locked];
    }

    private function touch(Cart $cart): void
    {
        $cart->forceFill(['version' => $cart->version + 1])->save();
    }
}
