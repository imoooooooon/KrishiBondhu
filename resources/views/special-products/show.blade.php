{{--
    One special product (route special-products.show, public). Issue #71, an addition to F11.
    Controller: SpecialProductController@show. The landing page's breaking news links here.
    Shows the photo (or a plain picture block), headline, product, price per unit, market (linked to its F12 page),
    the day it was seen, the story, "Breaking" while it is in the 3-day window, and the usual F11 price of the same
    product at that market when there is one. The contributor's name is never shown.
    $special: SpecialProduct with market. $usual: MarketPrice|null.
--}}
@use('App\Models\SpecialProduct')
<x-layouts.app :title="$special->title" :description="$special->product_name.' — '.$special->market->displayName()">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/special-products.css').'?v='.@filemtime(public_path('css/special-products.css')) }}">
    </x-slot:head>

    <div class="container">
        <article class="special-product stack stack-lg">
            <figure class="special-product__media">
                @if ($special->hasPhoto())
                    <x-ui.large-photo :src="$special->photoUrl('display')" :small-src="$special->photoUrl('thumb')" :alt="$special->product_name"
                        :width="$special->photo_width" :height="$special->photo_height" />
                @else
                    <div class="special-product__placeholder" aria-hidden="true"><x-ui.icon name="star" size="64" /></div>
                @endif
            </figure>

            <header class="stack stack-sm">
                <div class="cluster">
                    @if ($special->isBreaking())
                        <x-ui.badge tone="danger" icon="star">{{ __('Breaking') }}</x-ui.badge>
                    @endif
                    <span class="t-caption t-muted">{{ __('Seen on :date', ['date' => $special->seenOnForDisplay()]) }}</span>
                </div>
                <h1 class="t-title-1">{{ $special->title }}</h1>
                <p class="t-callout t-muted">{{ $special->product_name }}</p>
            </header>

            <div class="grid-2">
                <x-ui.card class="stack stack-sm">
                    <h2 class="t-title-3">{{ __('Price') }}</h2>
                    <p class="special-product__price"><x-ui.price :amount="$special->unit_price" :unit="$special->unitLabel()" /></p>
                    @if ($usual)
                        <p class="t-callout">
                            {{ __('Usual :product price here (:date):', ['product' => $usual->itemName(), 'date' => $usual->priceDateForDisplay()]) }}
                            <x-ui.price :amount="$usual->unit_price" :unit="$usual->unitLabel()" />
                        </p>
                        <a href="{{ route('market-prices.index', ['market' => $special->market_id, 'item' => $special->item_code]) }}">{{ __('See the market prices') }}</a>
                    @endif
                </x-ui.card>

                <x-ui.card class="stack stack-sm">
                    <h2 class="t-title-3">{{ __('Where') }}</h2>
                    <p>{{ $special->market->label() }}</p>
                    <a class="special-inline-icon" href="{{ route('markets.show', $special->market) }}"><x-ui.icon name="map-pin" size="16" />{{ __('How far is this market from me?') }}</a>
                </x-ui.card>
            </div>

            @if ($special->story)
                <section class="stack stack-sm" aria-labelledby="story-title">
                    <h2 class="t-title-3" id="story-title">{{ __('The story') }}</h2>
                    <p>{{ $special->story }}</p>
                </section>
            @endif

            <x-ui.alert tone="info">
                {{ __('Recorded by a Krishi Bondhu market price contributor who saw it at the market. Prices of special products are not normal market prices. Check at the market before you travel.') }}
            </x-ui.alert>
        </article>
    </div>
</x-layouts.app>
