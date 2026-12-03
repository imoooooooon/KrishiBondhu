{{--
    Review and confirm one order (route checkout.show, signed in). F5. Controller: CheckoutController@show.
    $review: built on the server from the cart group, F2 award or F3 agreement (CheckoutService), saved in the session
    under its token. Reading order (spec §8): seller → source → lines (quantity × price per unit = line subtotal) →
    delivery terms (F2) → goods subtotal and what it does NOT include → cancellation terms → Confirm order.
    The form sends only the token. Problems (sold out, short, hidden, changed) are listed and there is no button.
--}}
@use('App\Models\AgriculturalProduct')
@use('App\Models\CropListing')
@use('App\Models\Order')
@php
    $isCrop = $review['catalog'] === Order::CATALOG_CROP;
    $unitLabel = fn (string $code) => $isCrop ? CropListing::unitShortLabel($code) : AgriculturalProduct::unitShortLabel($code);
    $changed = session('checkout_problems') ?? []; // why the last confirmation was refused (shown once)
    $problems = $review['problems'];               // why THIS review cannot be confirmed
    $backUrl = match ($review['source']) {
        Order::SOURCE_BULK_AWARD => route('bulk-requests.show', $review['source_id']),
        Order::SOURCE_PRICE_OFFER => route('negotiations.show', $review['source_id']),
        default => route('cart.show'),
    };
@endphp
<x-layouts.app :title="__('Review your order')" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/orders.css').'?v='.@filemtime(public_path('css/orders.css')) }}"></x-slot:head>

    <x-ui.page-header :title="__('Review your order')">
        <x-slot:breadcrumbs><a href="{{ $backUrl }}">{{ $review['source'] === Order::SOURCE_CART ? __('Cart') : __('Back to the agreement') }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    @if ($changed !== [])
        <x-ui.alert tone="warning" role="alert" tabindex="-1" data-error-summary class="mb-6" :title="__('Your order was not placed. Please check the current terms below.')">
            <ul class="order-error-list">@foreach (array_unique($changed) as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif
    @if ($problems !== [])
        <x-ui.alert tone="warning" role="alert" tabindex="-1" data-error-summary class="mb-6" :title="__('This order cannot be placed as it is.')">
            <ul class="order-error-list">@foreach (array_unique($problems) as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif

    <section class="card order-review stack" aria-labelledby="review-title">
        <h2 class="t-title-2" id="review-title">
            {{ $isCrop ? __('Crops from a farmer') : __('Farm supplies from a seller') }}
        </h2>
        <p class="t-callout t-muted">{{ match ($review['source']) {
            Order::SOURCE_BULK_AWARD => __('From your selected bulk request offer: the agreed quantity and price, in full.'),
            Order::SOURCE_PRICE_OFFER => __('From your agreed bulk price: the agreed quantity and price, in full.'),
            default => __('From your cart, at today’s listed prices.'),
        } }}</p>

        <ul class="order-lines">
            @foreach ($review['lines'] as $line)
                @php $unit = $unitLabel($line['unit_code']); @endphp
                <li class="order-line order-line--review">
                    <span class="t-body-strong order-text">{{ $line['name'] }}</span>
                    <span class="t-num">{{ CropListing::localiseDigits(CropListing::trimDecimal($line['quantity'])) }} {{ $unit }} × <x-ui.price :amount="$line['unit_price']" :unit="$unit" /> =
                        <x-ui.price :amount="$line['line_subtotal']" :decimals="2" class="t-body-strong" /></span>
                </li>
            @endforeach
        </ul>

        @if ($review['delivery'])
            <dl class="order-facts">
                <div><dt>{{ __('Delivery') }}</dt><dd>{{ CropListing::deliveryLabels()[$review['delivery']['method']] ?? $review['delivery']['method'] }} · <span class="order-text">{{ $review['delivery']['area'] }}</span></dd></div>
                <div><dt>{{ __('Available from') }}</dt><dd>{{ CropListing::localiseDigits(\Illuminate\Support\Carbon::parse($review['delivery']['available_on'])->translatedFormat('j M Y')) }}</dd></div>
            </dl>
        @endif

        <p class="order-total t-title-2">{{ __('Goods subtotal') }}: <x-ui.price :amount="$review['goods_subtotal']" :decimals="2" /></p>
        <p class="t-callout">{{ __('This is the price of the goods only. Delivery is arranged with the seller and is not added here, and nothing is paid on the website yet.') }}</p>
        <p class="t-callout">{{ __('Confirming sets the stock aside for you. You can cancel the whole order until the seller starts processing it.') }}</p>

        @if ($problems === [])
            <form method="POST" action="{{ route('checkout.store') }}" data-submit-once>
                @csrf
                <input type="hidden" name="review_token" value="{{ $review['token'] }}">
                <x-ui.button type="submit" icon="circle-check" block>{{ __('Confirm order') }}</x-ui.button>
            </form>
            <p class="t-caption t-muted">{{ __('This review is valid for :minutes minutes. If prices or stock change before you confirm, you will see the new terms first.', ['minutes' => CropListing::localiseDigits((string) \App\Services\CheckoutService::REVIEW_MINUTES)]) }}</p>
        @else
            <x-ui.button variant="secondary" icon="arrow-left" :href="$backUrl">{{ $review['source'] === Order::SOURCE_CART ? __('Back to the cart') : __('Back to the agreement') }}</x-ui.button>
        @endif
    </section>

    <x-slot:scripts><script src="{{ asset('js/negotiations.js').'?v='.@filemtime(public_path('js/negotiations.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
