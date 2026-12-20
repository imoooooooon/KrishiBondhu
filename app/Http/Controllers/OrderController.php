<?php

namespace App\Http\Controllers;

use App\Http\Requests\Orders\ChangeOrderRequest;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F5: the buyer's purchases (orders.index, orders.show, orders.cancel; SRS "OrderController").
 * Received orders are ReceivedOrderController. Rules -> OrderService, access -> OrderPolicy.
 */
class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders, private readonly PaymentService $payments) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Order::class);
        $filter = in_array($request->query('filter'), Order::FILTERS, true) ? $request->query('filter') : 'all';

        $orders = Order::query()->purchasedBy($request->user())->status($filter)
            ->withCount('items')->with(['items:id,order_id,item_name', 'deliveryArrangement:id,order_id,total', 'settledPayment:id,order_id,status'])
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(Order::PER_PAGE)->withQueryString();

        return view('orders.index', ['orders' => $orders, 'filter' => $filter, 'area' => 'purchases']);
    }

    /** ?confirm=cancel shows the cancellation box (nothing changes until its button). */
    public function show(Request $request, Order $order): View
    {
        Gate::authorize('viewAsBuyer', $order);

        return view('orders.show', [
            'order' => $order->load(['items', 'events', 'deliveryArrangement', 'settledPayment', 'buyer:id,name,phone', 'seller:id,name,phone']),
            'viewer' => $request->user(),
            'paymentBlocker' => $this->payments->blocker($order),
            'confirmCancel' => $request->query('confirm') === 'cancel' && $order->isPlaced(),
        ]);
    }

    public function cancel(ChangeOrderRequest $request, Order $order): RedirectResponse
    {
        Gate::authorize('viewAsBuyer', $order);
        $this->orders->cancel($request->user(), $order, (int) $request->validated('version'));

        return redirect()->route('orders.show', $order)->with('status', __('Order cancelled. Its stock went back to the seller.'));
    }
}
