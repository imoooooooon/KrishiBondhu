<?php

namespace App\Http\Controllers;

use App\Http\Requests\Orders\AddToCartRequest;
use App\Http\Requests\Orders\UpdateCartItemRequest;
use App\Models\BulkRequestAward;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F5: the buyer's cart (cart.show, cart.items.store/update/destroy). Lines are grouped by seller; the ticked
 * lines of a group become one order on the review page. The cart holds no stock. Rules -> CartService.
 */
class CartController extends Controller
{
    public function __construct(private readonly CartService $carts) {}

    /** ?preview=1 returns only the small window under the header's cart icon (js/cart-preview.js). */
    public function show(Request $request): View
    {
        $buyer = $request->user();
        $cart = $this->carts->cartFor($buyer);
        $lines = $cart->items()->with(['cropListing.farmer:id,name', 'cropListing.coverPhoto', 'agriculturalProduct.seller:id,name'])->get();

        if ($request->boolean('preview')) {
            return view('cart._preview', ['lines' => $lines]);
        }

        // Agreed bulk deals (F2 awards, F3 agreements) that have not become an order yet: "Review order" links.
        $agreements = PriceOffer::query()->where('buyer_id', $buyer->id)->where('status', PriceOffer::STATUS_AGREED)
            ->whereDoesntHave('order')->orderByDesc('agreed_at')->limit(10)->get();
        $awards = BulkRequestAward::query()->whereHas('bulkRequest', fn ($q) => $q->where('buyer_id', $buyer->id))
            ->whereNotIn('bulk_request_id', Order::query()->whereNotNull('bulk_request_award_id')->select('bulk_request_award_id'))
            ->orderByDesc('selected_at')->limit(10)->get();

        return view('cart.show', [
            'cart' => $cart,
            'groups' => $lines->groupBy(fn (CartItem $line) => $line->groupKey()),
            'agreements' => $agreements,
            'awards' => $awards,
        ]);
    }

    /** Add from a crop or farm-supply page; back to that page with a link to the cart. */
    public function store(AddToCartRequest $request): RedirectResponse
    {
        $item = $request->item();
        $this->carts->add($request->user(), $item, $request->validated('cart_quantity'), $request->validated('cart_token'));

        return redirect()->to($item->publicUrl())->with('cart_status', __('Added to your cart. Nothing is reserved until you confirm the order.'));
    }

    public function update(UpdateCartItemRequest $request, CartItem $item): RedirectResponse
    {
        $this->carts->update($request->user(), $item, $request->validated('quantity'), (int) $request->validated('cart_version'));

        return redirect()->route('cart.show')->with('status', __('Quantity updated.'));
    }

    public function destroy(UpdateCartItemRequest $request, CartItem $item): RedirectResponse
    {
        $this->carts->remove($request->user(), $item, (int) $request->validated('cart_version'));

        return redirect()->route('cart.show')->with('status', __('Removed from your cart.'));
    }
}
