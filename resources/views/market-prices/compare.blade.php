{{--
    Market price comparison (route market-prices.compare, public). F13. Controller: PriceComparisonController@index.
    The visitor chooses a product, sell or buy, and (optionally) wholesale or retail. The page ranks that product's
    latest actual price at each market: selling = highest first, buying = cheapest first. Retail and wholesale are
    never mixed. The ranking comes from MarketPriceService::comparison(); this view only formats it.
    Contributors' names and notes are never shown. The form is a plain GET form: it works without JavaScript and a
    comparison can be shared.

    $item, $itemName: the chosen product (null = nothing chosen yet). $mode: sell|buy. $type: wholesale|retail in use.
    $typeChosen: the type the visitor picked, or null for "the usual one". $comparison: null, or
    ['ranked' => prices, 'older' => prices, 'recent' => bool] (see the service).
--}}
@use('App\Models\MarketPrice')
@use('App\Models\CropListing')
@use('App\Services\MarketPriceService')
@php
    $typeName = mb_strtolower(MarketPrice::typeLabels()[$type]);
    $intraday = $item !== null && MarketPrice::changesDuringDay($item);
    $ranked = $comparison['ranked'] ?? collect();
    $older = $comparison['older'] ?? collect();
    $recentDays = CropListing::localiseDigits((string) MarketPriceService::COMPARISON_RECENT_DAYS);
@endphp
<x-layouts.app :title="__('Compare market prices')" :description="__('Compare the latest price of a farm product at every market: where to sell for the most, or buy for the least.')">
    <div class="container">
        <x-ui.page-header :title="__('Compare market prices')"
            :subtitle="__('Choose a product to see its latest price at every market, side by side. Prices are recorded by market price contributors.')">
            <x-slot:breadcrumbs><a href="{{ route('market-prices.index') }}">{{ __('Market prices') }}</a></x-slot:breadcrumbs>
        </x-ui.page-header>

        @if ($errors->any())
            <x-ui.alert tone="danger" role="alert" class="mb-6" :title="__('This comparison could not be shown')">
                <ul class="stack stack-sm">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <form method="GET" action="{{ route('market-prices.compare') }}" class="card stack mb-6" role="search" aria-label="{{ __('Compare market prices') }}">
            <div class="grid">
                <x-ui.select name="item" :label="__('Product')" :value="$item ?? ''" :options="MarketPrice::itemOptions()" :placeholder="__('Choose a product')" required />
                <x-ui.select name="type" :label="__('Price type')" :value="$typeChosen ?? ''"
                    :options="['' => __('Usual: wholesale to sell, retail to buy')] + MarketPrice::typeLabels()" />
            </div>
            <fieldset class="fieldset">
                <legend class="field__label">{{ __('I want to') }}</legend>
                <div class="check-grid">
                    <x-ui.checkbox type="radio" name="mode" value="sell" :label="__('Sell: highest price first')" :checked="$mode === 'sell'" />
                    <x-ui.checkbox type="radio" name="mode" value="buy" :label="__('Buy: cheapest price first')" :checked="$mode === 'buy'" />
                </div>
            </fieldset>
            <div class="cluster">
                <x-ui.button type="submit" size="md" icon="scale">{{ __('Compare') }}</x-ui.button>
            </div>
        </form>

        @if ($comparison === null)
            <x-ui.empty-state icon="scale" :title="__('Choose a product to compare')"
                :description="__('You will see its latest price at every market. Selling? The market that pays the most comes first. Buying? The cheapest comes first.')" />
        @elseif ($ranked->isEmpty())
            <x-ui.empty-state icon="trending-up" :title="__('No :type prices for :item yet', ['type' => $typeName, 'item' => $itemName])"
                :description="__('Prices appear here as soon as a market price contributor records them.')">
                <x-ui.button size="md" variant="secondary"
                    :href="route('market-prices.compare', ['item' => $item, 'mode' => $mode, 'type' => $type === 'retail' ? 'wholesale' : 'retail'])">
                    {{ $type === 'retail' ? __('Compare wholesale prices instead') : __('Compare retail prices instead') }}
                </x-ui.button>
            </x-ui.empty-state>
        @else
            <section class="stack" aria-labelledby="ranking-title">
                <h2 class="t-title-2" id="ranking-title">
                    {{ $mode === 'sell'
                        ? __(':item: where to sell (:type prices, highest first)', ['item' => $itemName, 'type' => $typeName])
                        : __(':item: where to buy (:type prices, cheapest first)', ['item' => $itemName, 'type' => $typeName]) }}
                </h2>

                @unless ($comparison['recent'])
                    <x-ui.alert tone="warning" :title="__('No market has a price from the last :days days', ['days' => $recentDays])">
                        {{ __('These are the latest prices recorded at each market. Check how old each one is: prices may have changed since.') }}
                    </x-ui.alert>
                @endunless

                @if ($ranked->count() === 1)
                    <x-ui.alert tone="info">{{ __('Only one market has a price, so there is nothing to compare it with yet.') }}</x-ui.alert>
                @endif

                <div class="table-wrap">
                    <table class="table">
                        <caption class="visually-hidden">{{ __('Latest :type price of :item at each market', ['type' => $typeName, 'item' => $itemName]) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="num">{{ __('Rank') }}</th>
                                <th scope="col">{{ __('Market') }}</th>
                                <th scope="col" class="num">{{ __('Price') }}</th>
                                <th scope="col">{{ __('Price type') }}</th>
                                <th scope="col">{{ __('Last updated') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ranked as $index => $price)
                                <tr>
                                    <td class="num t-num">{{ CropListing::localiseDigits((string) ($index + 1)) }}</td>
                                    <th scope="row">{{ $price->market->label() }}</th>
                                    <td class="num"><x-ui.price :amount="$price->unit_price" :decimals="2" :unit="$price->unitLabel()" /></td>
                                    <td>{{ $price->typeLabel() }}</td>
                                    <td class="t-num">
                                        {{ $price->priceDateForDisplay() }}@if ($intraday) · {{ $price->sessionLabel() }}@endif
                                        <span class="t-caption t-muted"><br>{{ $price->ageLabel() }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            @if ($older->isNotEmpty())
                <section class="stack mt-8" aria-labelledby="older-title">
                    <h2 class="t-title-2" id="older-title">{{ __('Markets with an older price (not ranked)') }}</h2>
                    <p class="t-callout t-muted">{{ __('Their latest price is more than :days days old, so it is not compared with the recent prices above.', ['days' => $recentDays]) }}</p>
                    <div class="table-wrap">
                        <table class="table">
                            <caption class="visually-hidden">{{ __('Markets with an older price') }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Market') }}</th>
                                    <th scope="col" class="num">{{ __('Price') }}</th>
                                    <th scope="col">{{ __('Price type') }}</th>
                                    <th scope="col">{{ __('Last updated') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($older as $price)
                                    <tr>
                                        <th scope="row">{{ $price->market->label() }}</th>
                                        <td class="num"><x-ui.price :amount="$price->unit_price" :decimals="2" :unit="$price->unitLabel()" /></td>
                                        <td>{{ $price->typeLabel() }}</td>
                                        <td class="t-num">
                                            {{ $price->priceDateForDisplay() }}@if ($intraday) · {{ $price->sessionLabel() }}@endif
                                            <span class="t-caption t-muted"><br>{{ $price->ageLabel() }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        @endif
    </div>
</x-layouts.app>
