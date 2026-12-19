<?php

namespace App\Http\Controllers;

use App\Http\Requests\Orders\ConfirmOrderRequest;
use App\Models\Order;
use App\Services\CheckoutService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F5: review and confirm (checkout.show, checkout.store). One review per page view, saved in the buyer's session under
 * its own token (so two tabs keep two reviews). GET never changes anything; only "Confirm order" (POST) places an order.
 * F4: the same page asks how the goods are delivered and shows every cost; "Confirm order" appears once they are known.
 * The delivery address is sent only with the confirmation, so it is never in a link, the browser history or a server log.
 *
 * What to review, from the query string: ?seller={id}&catalog=crop|supply (a cart group; &items[]={cart line} for only
 * the ticked lines, which is what the cart page sends), ?award={bulk request id}
 * (an F2 selected offer) or ?agreement={negotiation id} (an F3 agreed price). The delivery choice is added to it:
 * &delivery={type}&district={district}. Unknown values count as not chosen yet (DeliveryCostService::quote).
 */
class CheckoutController extends Controller
{
    public const SESSION_KEY = 'checkout_reviews';

    public function __construct(private readonly CheckoutService $checkout) {}

    public function show(Request $request): View|RedirectResponse
    {
        $buyer = $request->user();
        $text = fn (string $key): ?string => is_string($request->query($key)) ? $request->query($key) : null;
        [$method, $district] = [$text('delivery'), $text('district')];

        if ($request->filled('award') || $request->filled('agreement')) {
            $source = $request->filled('award') ? Order::SOURCE_BULK_AWARD : Order::SOURCE_PRICE_OFFER;
            $id = (int) $request->query($source === Order::SOURCE_BULK_AWARD ? 'award' : 'agreement');
            $review = $source === Order::SOURCE_BULK_AWARD ? $this->checkout->reviewAward($buyer, $id, $district) : $this->checkout->reviewAgreement($buyer, $id, $method, $district);
            $existing = $this->checkout->existingOrderFor($source, $id);
            if ($existing) {
                return redirect()->route('orders.show', $existing)->with('status', __('This agreement already became this order. One agreement makes one order.'));
            }
        } else {
            $catalog = $request->query('catalog') === Order::CATALOG_SUPPLY ? Order::CATALOG_SUPPLY : Order::CATALOG_CROP;
            $only = $request->has('items') ? array_map('intval', array_filter((array) $request->query('items'), 'is_scalar')) : null;
            try {
                $review = $this->checkout->reviewCartGroup($buyer, $catalog.'-'.(int) $request->query('seller'), $method, $district, $only);
            } catch (ModelNotFoundException $e) {
                if ($only === null) {
                    throw $e;
                }

                return redirect()->route('cart.show')->withErrors(['items' => __('Tick at least one item in your cart to order it.')]);
            }
        }

        // Keep the newest few reviews only.
        $reviews = collect($request->session()->get(self::SESSION_KEY, []))->take(-9)->put($review['token'], $review)->all();
        $request->session()->put(self::SESSION_KEY, $reviews);

        return view('checkout.show', ['review' => $review, 'district' => $district]);
    }

    public function store(ConfirmOrderRequest $request): RedirectResponse
    {
        $token = $request->validated('review_token');

        [$order, $created] = $this->checkout->confirm($request->user(), $token, $request->review(), $request->validated('delivery_address'));
        $request->session()->forget(self::SESSION_KEY.'.'.$token);

        return redirect()->route('orders.show', $order)->with('status', $created
            ? __('Order placed. The stock is set aside for you; you can cancel until the seller starts processing.')
            : __('This order was already placed from your earlier confirmation. Nothing was ordered twice.'));
    }
}
