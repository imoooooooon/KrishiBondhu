{{--
    Order lists (F5). One view, three areas (controller passes $area):
      purchases (orders.index, OrderController)       — orders this account placed as a buyer;
      crop      (farmer.orders.index, ReceivedOrderController) — crop orders received as a farmer;
      supply    (seller.orders.index, ReceivedOrderController) — farm-supply orders received as a seller.
    Filters (?filter=): all, placed, processing, completed, cancelled. Cards show copied order data only.
--}}
@use('App\Models\CropListing')
@use('App\Models\Order')
@php
    $route = match ($area) { 'crop' => 'farmer.orders.index', 'supply' => 'seller.orders.index', default => 'orders.index' };
    $title = match ($area) { 'crop' => __('Crop orders received'), 'supply' => __('Farm-supply orders received'), default => __('My purchases') };
    $subtitle = match ($area) {
        'crop', 'supply' => __('Orders buyers placed with you. Start processing when you begin preparing an order: after that the buyer can no longer cancel it.'),
        default => __('Orders you placed. You can cancel an order until the seller starts processing it.'),
    };
    $viewer = auth()->user();
@endphp
<x-layouts.app :title="$title">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/orders.css').'?v='.@filemtime(public_path('css/orders.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="$title" :subtitle="$subtitle">
            <x-slot:breadcrumbs><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></x-slot:breadcrumbs>
            @if ($area === 'purchases')
                <x-slot:actions><x-ui.button size="md" variant="secondary" icon="shopping-cart" :href="route('cart.show')">{{ __('Cart') }}</x-ui.button></x-slot:actions>
            @endif
        </x-ui.page-header>

        <nav class="cluster order-tabs" aria-label="{{ __('Order status filter') }}">
            @foreach (['all' => __('All')] + Order::statusLabels() as $key => $label)
                <x-ui.chip :href="route($route, ['filter' => $key])" :selected="$filter === $key">{{ $label }}</x-ui.chip>
            @endforeach
        </nav>

        @if ($orders->isEmpty())
            @if ($area === 'purchases')
                <x-ui.empty-state icon="receipt" :title="__('No orders here')" :description="__('Add crops or farm supplies to your cart and confirm an order. It appears here with its status.')">
                    <x-ui.button size="md" icon="wheat" :href="route('marketplace.index')">{{ __('Browse crops') }}</x-ui.button>
                </x-ui.empty-state>
            @else
                <x-ui.empty-state icon="package" :title="__('No orders here')" :description="__('When a buyer confirms an order for one of your items, it appears here and the stock is taken from your listing.')" />
            @endif
        @else
            <p class="t-callout t-muted mb-4" role="status">{{ trans_choice(':count order|:count orders', $orders->total(), ['count' => CropListing::localiseDigits((string) $orders->total())]) }}</p>
            <div class="list-group">
                @foreach ($orders as $order)
                    @php
                        $total = $order->deliveryArrangement?->total; // orders placed before F4 have the goods only
                        $names = $order->items->pluck('item_name')->take(2)->implode(', ').($order->items_count > 2 ? ' …' : '');
                    @endphp
                    <x-ui.list-row :icon="$order->catalog === Order::CATALOG_CROP ? 'wheat' : 'store'" :href="$order->urlFor($viewer)"
                        :title="$order->reference().' · '.$names"
                        :subtitle="__($total ? 'Total ৳:total' : 'Goods subtotal ৳:total', ['total' => \App\Models\PriceOffer::takaForDisplay($total ?? (string) $order->goods_subtotal)]).' · '.__('Updated :date', ['date' => \App\Models\PriceOffer::timestampForDisplay($order->updated_at)])">
                        <span class="order-badges">
                            @include('orders._status')
                            @include('orders._payment-badge')
                        </span>
                    </x-ui.list-row>
                @endforeach
            </div>
            {{ $orders->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
