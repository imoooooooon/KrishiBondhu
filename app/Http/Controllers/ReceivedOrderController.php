<?php

namespace App\Http\Controllers;

use App\Http\Requests\Orders\ChangeOrderRequest;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F5 (and F25's "received orders"): orders received by a seller. Two areas with the same screens:
 * crop orders at farmer.orders.* (Farmer role) and farm-supply orders at seller.orders.* (Seller role).
 * The area is taken from the route name, so a crop order never opens in the seller area and the reverse.
 */
class ReceivedOrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request): View
    {
        $catalog = $this->catalog($request);
        Gate::authorize('receive', [Order::class, $catalog]);
        $filter = in_array($request->query('filter'), Order::FILTERS, true) ? $request->query('filter') : 'all';

        $orders = Order::query()->soldBy($request->user(), $catalog)->status($filter)
            ->withCount('items')->with(['items:id,order_id,item_name', 'deliveryArrangement:id,order_id,total', 'settledPayment:id,order_id,status'])
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(Order::PER_PAGE)->withQueryString();

        return view('orders.index', ['orders' => $orders, 'filter' => $filter, 'area' => $catalog]);
    }

    public function show(Request $request, Order $order): View
    {
        Gate::authorize('viewAsSeller', [$order, $this->catalog($request)]);

        return view('orders.show', ['order' => $order->load(['items', 'events', 'deliveryArrangement', 'settledPayment', 'buyer:id,name,phone', 'seller:id,name,phone']), 'viewer' => $request->user(), 'confirmCancel' => false]);
    }

    /** Start processing or complete (status = processing | completed). */
    public function status(ChangeOrderRequest $request, Order $order): RedirectResponse
    {
        $catalog = $this->catalog($request);
        Gate::authorize('viewAsSeller', [$order, $catalog]);
        $saved = $this->orders->advance($request->user(), $order, $catalog, $request->validated('status'), (int) $request->validated('version'));

        return redirect()->to($saved->urlFor($request->user()))->with('status', $saved->status === Order::STATUS_COMPLETED
            ? __('Order completed.')
            : __('Processing started. The buyer can no longer cancel this order.'));
    }

    private function catalog(Request $request): string
    {
        return str_starts_with((string) $request->route()->getName(), 'farmer.') ? Order::CATALOG_CROP : Order::CATALOG_SUPPLY;
    }
}
