{{--
    Public product page (route shop.show). F25. Controller: ShopController@show.
    It separates the two ways to buy:
      - fixed price, for small purchases (F5's cart and orders, cart/_add-form; delivery and costs are chosen at checkout, F4);
      - bulk offers, for large orders, if the seller accepts them (negotiation is F3, negotiations/_offer-box).
    Paying online (F26) starts from the order page, after the seller starts processing.
    The seller's private lowest bulk price is never shown here (_facts is included without showPrivate).
--}}
<x-layouts.app :title="$product->name" :description="\Illuminate\Support\Str::limit($product->description, 150)">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/shop.css').'?v='.@filemtime(public_path('css/shop.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/negotiations.css').'?v='.@filemtime(public_path('css/negotiations.css')) }}">
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="$product->name" class="supply-text">
            <x-slot:breadcrumbs>
                <a href="{{ route('shop.index') }}">{{ __('Farm supplies') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('shop.index', ['category' => $product->category]) }}">{{ $product->categoryLabel() }}</a>
            </x-slot:breadcrumbs>
        </x-ui.page-header>

        @if ($isOwner)
            <x-ui.alert tone="info" class="mb-6" :title="__('This is your product')">
                {{ __('Buyers see this page. Your lowest bulk price is not shown here.') }}
                <a href="{{ route('seller.products.show', $product) }}">{{ __('Manage this product') }}</a>
            </x-ui.alert>
        @endif

        <div class="supply-layout">
            <div class="stack">
                @include('agricultural-products._photo')
                <x-ui.card class="stack">
                    <h2 class="t-title-3">{{ __('Product details') }}</h2>
                    @include('agricultural-products._facts')
                    <p class="t-caption t-muted"><x-ui.icon name="user" size="14" /> {{ __('Sold by an agricultural product seller on Krishi Bondhu') }}</p>
                    <p class="t-caption t-muted supply-inline-icon"><x-ui.icon name="clock" size="14" /> <time datetime="{{ $product->published_at?->toIso8601String() }}">{{ __('Listed :date', ['date' => $product->listedAtForDisplay()]) }}</time></p>
                </x-ui.card>
            </div>

            <div class="stack">
                {{-- Small purchase at the fixed price --}}
                <section class="card stack stack-sm" aria-labelledby="buy-fixed">
                    <h2 class="t-title-3" id="buy-fixed">{{ __('Buy at the fixed price') }}</h2>
                    <x-ui.price :amount="$product->unit_price" :unit="$product->unitLabel()" class="t-display supply-price" />
                    <p class="t-callout t-muted">{{ __('For small purchases. Everyone pays this price per :unit; there is no bargaining.', ['unit' => $product->unitLabel()]) }}</p>
                    <div>@include('agricultural-products._stock-badge')</div>
                    @if ($product->isOutOfStock())
                        <p class="t-callout">{{ __('This product is out of stock and cannot be bought until the seller restocks.') }}</p>
                    @endif
                    <div class="supply-buy-delivery stack stack-sm">
                        <h3 class="t-body-strong">{{ __('Delivery options') }}</h3>
                        @if ($product->public_area)
                            <p class="t-callout supply-text supply-inline-icon"><x-ui.icon name="map-pin" size="16" /> {{ __('Sold from :area', ['area' => $product->public_area]) }}</p>
                        @endif
                        @include('agricultural-products._delivery')
                        <p class="t-caption t-muted">{{ __('Delivery cost is not included in the price.') }}</p>
                    </div>
                    {{-- F5: the cart (the out-of-stock text above replaces it when the stock is 0). --}}
                    @unless ($product->isOutOfStock())
                        @include('cart._add-form', ['item' => $product])
                    @endunless
                </section>

                {{-- Large order: a bulk offer, only when the seller accepts them --}}
                <section class="card stack stack-sm" aria-labelledby="buy-bulk">
                    <h2 class="t-title-3" id="buy-bulk">{{ __('Bulk order') }}</h2>
                    @if ($product->acceptsBulkOffers())
                        {{-- F3: the same offer form and rules as crop listings. --}}
                        <div class="stack stack-sm negotiation-offer-box" id="bulk-offer">
                            @include('negotiations._offer-box', ['item' => $product, 'action' => route('shop.offers.store', $product)])
                        </div>
                    @else
                        <p class="t-callout t-muted">{{ __('This seller sells at the fixed price only. Bulk offers are not accepted for this product.') }}</p>
                    @endif
                </section>

                <x-ui.alert tone="neutral">
                    {{ __('Orders are confirmed on the website. You see the delivery charge and the full cost before confirming, and you pay nothing at that moment. Settle the payment with the seller, or pay online from the order page when that is offered.') }}
                </x-ui.alert>
            </div>
        </div>

        @if ($moreProducts->isNotEmpty())
            <section class="supply-more" aria-labelledby="more-title">
                <h2 class="t-title-2" id="more-title">{{ __('More :category', ['category' => $product->categoryLabel()]) }}</h2>
                <ul class="grid supply-grid supply-shop-grid">
                    @foreach ($moreProducts as $other)
                        <li>@include('shop._card', ['product' => $other])</li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    {{-- F3: focuses the offer box's error summary and stops a double tap on "Send bulk offer". --}}
    <x-slot:scripts><script src="{{ asset('js/negotiations.js').'?v='.@filemtime(public_path('js/negotiations.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
