{{--
    One order (F5): the buyer's page (orders.show) or the seller's (farmer.orders.show / seller.orders.show).
    Reading order (spec §8): reference and status → who acts next → the copied lines → the confirmed delivery and
    costs (F4; orders placed before F4 show the goods only) → delivery terms (F2) → how to reach
    the other side (F4) → the action this viewer may take → the dated timeline.
    Buyer: "Cancel order" while placed (?confirm=cancel shows the confirmation box first).
    Seller: "Start processing" (with its consequence), then "Mark as completed". Forms send the order version.
--}}
@use('App\Models\CropListing')
@use('App\Models\Order')
@use('App\Models\PriceOffer')
@php
    $isBuyer = $order->isBuyer($viewer);
    $arrangement = $order->deliveryArrangement;
    $statusRoute = $order->catalog === Order::CATALOG_CROP ? 'farmer.orders.status' : 'seller.orders.status';
    $listRoute = $isBuyer ? 'orders.index' : ($order->catalog === Order::CATALOG_CROP ? 'farmer.orders.index' : 'seller.orders.index');
    $seller = $order->catalog === Order::CATALOG_CROP ? __('the farmer') : __('the seller');
    $sellerCap = $order->catalog === Order::CATALOG_CROP ? __('The farmer') : __('The seller');
    $next = match ($order->status) {
        Order::STATUS_PLACED => $isBuyer ? __('Waiting for :party to start processing. You can still cancel.', ['party' => $seller]) : __('Your turn: start processing when you begin preparing this order.'),
        Order::STATUS_PROCESSING => $isBuyer ? __(':party is preparing your order. It can no longer be cancelled.', ['party' => $sellerCap]) : __('Mark the order as completed when the buyer has received it.'),
        Order::STATUS_COMPLETED => __('This order is completed.'),
        default => __('This order was cancelled. Its stock went back to the seller.'),
    };
@endphp
<x-layouts.app :title="$order->reference()">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/orders.css').'?v='.@filemtime(public_path('css/orders.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="$order->reference()" :subtitle="$isBuyer ? __('Your purchase') : __('An order you received')">
            <x-slot:breadcrumbs><a href="{{ route($listRoute) }}">{{ $isBuyer ? __('My purchases') : __('Orders received') }}</a></x-slot:breadcrumbs>
            <x-slot:actions>@include('orders._status')</x-slot:actions>
        </x-ui.page-header>

        @if (session('status'))
            <x-ui.alert tone="success" role="status" class="mb-6">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert tone="danger" role="alert" tabindex="-1" data-error-summary class="mb-6">{{ $errors->first() }}</x-ui.alert>
        @endif

        <div class="order-layout">
            <div class="stack stack-lg">
                <section class="card order-review stack" aria-labelledby="order-title">
                    <h2 class="t-title-3" id="order-title">{{ $next }}</h2>
                    <ul class="order-lines">
                        @foreach ($order->items as $line)
                            <li class="order-line order-line--review">
                                <span class="t-body-strong order-text">{{ $line->item_name }}</span>
                                <span class="t-num">{{ $line->quantityForDisplay() }} {{ $line->unitLabel() }} × <x-ui.price :amount="$line->unit_price" :unit="$line->unitLabel()" /> =
                                    <x-ui.price :amount="$line->line_subtotal" :decimals="2" class="t-body-strong" /></span>
                            </li>
                        @endforeach
                    </ul>
                    @include('orders._costs', [
                        'goods' => $order->goods_subtotal, 'costs' => $arrangement?->costs(), 'method' => $arrangement?->label($isBuyer),
                        'buyerDistrict' => $arrangement?->buyer_district, 'sellerDistrict' => $arrangement?->seller_district, 'weightKg' => $arrangement?->weight_kg,
                    ])
                    <dl class="order-facts">
                        <div><dt>{{ __('Source') }}</dt><dd>{{ $order->sourceLabel() }}</dd></div>
                        @if ($order->deliveryLabel())
                            <div><dt>{{ __('Delivery') }}</dt><dd>{{ $order->deliveryLabel() }} · <span class="order-text">{{ $order->delivery_area }}</span></dd></div>
                            <div><dt>{{ __('Available from') }}</dt><dd>{{ CropListing::localiseDigits($order->available_on->translatedFormat('j M Y')) }}</dd></div>
                        @endif
                        <div><dt>{{ __('Placed') }}</dt><dd><time datetime="{{ $order->placed_at->toIso8601String() }}">{{ PriceOffer::timestampForDisplay($order->placed_at) }}</time></dd></div>
                        <div><dt>{{ __('Payment') }}</dt><dd>{{ $isBuyer && $paymentBlocker === null ? __('Pay online below, or settle it with the other side.') : ($arrangement ? __('Not handled on the website yet. Settle the payment with the other side.') : __('Not handled on the website yet. Settle the payment and delivery with the other side.')) }}</dd></div>
                    </dl>
                </section>

                @if ($isBuyer)
                    @include('payments._pay')
                @endif

                @include('orders._contact')

                {{-- Buyer: cancel while placed. --}}
                @if ($isBuyer && $order->isPlaced())
                    @if ($confirmCancel)
                        <section class="card order-confirm" id="confirm" tabindex="-1" aria-labelledby="cancel-title">
                            <h2 class="t-title-2" id="cancel-title">{{ __('Cancel :reference?', ['reference' => $order->reference()]) }}</h2>
                            <p>{{ __('The whole order is cancelled and every item’s quantity goes back to the seller’s stock. The order stays in your history. This cannot be undone.') }}</p>
                            <form method="POST" action="{{ route('orders.cancel', $order) }}" class="cluster" data-submit-once>
                                @csrf
                                <input type="hidden" name="version" value="{{ $order->version }}">
                                <input type="hidden" name="confirm" value="1">
                                <x-ui.button type="submit" variant="danger" icon="x">{{ __('Yes, cancel order') }}</x-ui.button>
                                <x-ui.button variant="tertiary" :href="route('orders.show', $order)">{{ __('Keep the order') }}</x-ui.button>
                            </form>
                        </section>
                    @else
                        <div><x-ui.button variant="tertiary" icon="x" :href="route('orders.show', [$order, 'confirm' => 'cancel']).'#confirm'">{{ __('Cancel order') }}</x-ui.button></div>
                    @endif
                @endif

                {{-- Seller: the next step. --}}
                @if (! $isBuyer && $order->nextSellerStatus())
                    <section class="card order-actions stack stack-sm" aria-labelledby="next-title">
                        <h2 class="t-title-3" id="next-title">{{ $order->isPlaced() ? __('Start processing') : __('Mark as completed') }}</h2>
                        <p class="t-callout">{{ $order->isPlaced()
                            ? __('Once processing starts, the buyer can no longer cancel this order. The stock was already taken when the order was placed.')
                            : __('Completing changes no stock. Do it when the buyer has received the goods.') }}</p>
                        <form method="POST" action="{{ route($statusRoute, $order) }}" data-submit-once>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="version" value="{{ $order->version }}">
                            <input type="hidden" name="status" value="{{ $order->nextSellerStatus() }}">
                            <x-ui.button type="submit" :icon="$order->isPlaced() ? 'package' : 'circle-check'">{{ $order->isPlaced() ? __('Start processing') : __('Mark as completed') }}</x-ui.button>
                        </form>
                    </section>
                @endif
            </div>

            <section class="order-section" aria-labelledby="history-title">
                <h2 class="t-title-2" id="history-title">{{ __('History') }}</h2>
                <ol class="order-timeline">
                    @foreach ($order->events as $event)
                        <li class="order-event order-event--{{ $event->status }}">
                            <p class="t-body-strong">{{ $event->describeFor($viewer, $order) }}</p>
                            <p class="t-caption t-muted"><time datetime="{{ $event->created_at->toIso8601String() }}">{{ PriceOffer::timestampForDisplay($event->created_at) }}</time></p>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>

    <x-slot:scripts><script src="{{ asset('js/negotiations.js').'?v='.@filemtime(public_path('js/negotiations.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
