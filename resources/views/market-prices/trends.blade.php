{{--
    Market price trends (route market-prices.trends, public). F14. Controller: PriceTrendController@index.
    The visitor chooses one product, one market, wholesale or retail, and a period. The page shows a summary, a
    chart and a table with one row per day that has a saved price. Days without a price are not listed and never guessed.
    The numbers come from MarketPriceService::trend(); this view only formats them. Contributors' names and notes are
    never shown. The form is a plain GET form: it works without JavaScript and a trend can be shared.

    $item, $itemName, $market: the choice (null = not chosen yet). $type: wholesale|retail. $days: the period.
    $trend: null until a product and a market are chosen, otherwise ['days', 'summary', 'older'] (see the service).
    $chart: PriceTrendChart::build(), or null with fewer than two days (there is no line to draw).
--}}
@use('App\Models\MarketPrice')
@use('App\Models\CropListing')
@use('App\Services\MarketPriceService')
@php
    $periods = [];
    foreach (MarketPriceService::TREND_PERIODS as $length) {
        $periods[$length] = $length === 365 ? __('Last 1 year') : CropListing::localiseDigits(__('Last :days days', ['days' => $length]));
    }
    $typeName = mb_strtolower(MarketPrice::typeLabels()[$type]);
    $otherType = $type === 'retail' ? 'wholesale' : 'retail';
    $unit = $item ? MarketPrice::unitName(MarketPrice::ITEMS[$item][1]) : '';
    $intraday = MarketPrice::changesDuringDay($item);
    $trendLink = fn (array $change) => route('market-prices.trends', $change + ['item' => $item, 'market' => $market?->id, 'type' => $type, 'days' => $days]).'#results';
    $summary = $trend['summary'] ?? null;
@endphp
<x-layouts.app :title="__('Price trends')" :description="__('See how the price of a farm product changed at one market over the last week, month, 3 months or year.')">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/markets.css').'?v='.@filemtime(public_path('css/markets.css')) }}">
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Price trends')"
            :subtitle="__('Choose a product, a market and a period to see how the price changed. Prices are recorded by market price contributors.')">
            <x-slot:breadcrumbs><a href="{{ route('market-prices.index') }}">{{ __('Market prices') }}</a></x-slot:breadcrumbs>
        </x-ui.page-header>

        <form method="GET" action="{{ route('market-prices.trends') }}#results" class="card stack mb-6" role="search" aria-label="{{ __('Price trends') }}">
            <div class="grid">
                <x-ui.select name="item" :label="__('Product')" :value="$item ?? ''" :options="MarketPrice::itemOptions()" :keywords="MarketPrice::itemSearchWords()" :placeholder="__('Choose a product')" required />
                <x-ui.select name="market" :label="__('Market')" :value="$market?->id ?? ''" :options="$markets" :keywords="$marketWords" :placeholder="__('Choose a market')" required />
                <x-ui.select name="type" :label="__('Price type')" :value="$type" :options="array_reverse(MarketPrice::typeLabels())" />
                <x-ui.select name="days" :label="__('Period')" :value="$days" :options="$periods" />
            </div>
            <div class="cluster">
                <x-ui.button type="submit" size="md" icon="trending-up">{{ __('Show trend') }}</x-ui.button>
            </div>
        </form>

        <div id="results" class="compare-results">
        @if ($trend === null)
            <x-ui.empty-state icon="trending-up" :title="__('Choose a product and a market')"
                :description="__('You will see the price saved for each day, and the lowest, highest and average price in the period.')" />
        @elseif ($summary === null)
            <x-ui.empty-state icon="trending-up" :title="__('No :type prices for :item at :market in this period', ['type' => $typeName, 'item' => $itemName, 'market' => $market->displayName()])"
                :description="$trend['older']
                    ? __('The latest saved price is from :date. Choose a longer period to see older prices.', ['date' => $trend['older']->priceDateForDisplay()])
                    : __('Nobody has recorded one yet. Try the other price type, or see which markets have a price for this product.')">
                @if ($trend['older'] && $days !== 365)
                    <x-ui.button size="md" :href="$trendLink(['days' => 365])">{{ __('Show the last 1 year') }}</x-ui.button>
                @endif
                <x-ui.button size="md" variant="secondary" :href="$trendLink(['type' => $otherType])">
                    {{ $otherType === 'wholesale' ? __('Show wholesale prices') : __('Show retail prices') }}
                </x-ui.button>
                <x-ui.button size="md" variant="secondary" icon="scale" :href="route('market-prices.compare', ['item' => $item, 'type' => $type])">{{ __('Compare markets') }}</x-ui.button>
            </x-ui.empty-state>
        @else
            <section class="stack" aria-labelledby="trend-title">
                <div class="stack stack-sm">
                    <h2 class="t-title-2" id="trend-title">{{ __(':item at :market', ['item' => $itemName, 'market' => $market->displayName()]) }}</h2>
                    <p class="t-callout t-muted">
                        {{ MarketPrice::typeLabels()[$type] }} · {{ $periods[$days] }} ·
                        {{ CropListing::localiseDigits(__('Days with a saved price: :count of :days', ['count' => $trend['days']->count(), 'days' => $days])) }}
                    </p>
                </div>

                @if ($trend['days']->count() === 1)
                    <x-ui.alert tone="info">{{ __('Only one day in this period has a price, so there is no change to show yet.') }}</x-ui.alert>
                @endif

                <div class="grid trend-summary">
                    <div class="card stat">
                        <h3 class="t-caption t-muted">{{ __('Latest price') }}</h3>
                        <p class="stat__value"><x-ui.price :amount="$summary['latest']->unit_price" :decimals="2" :unit="$unit" /></p>
                        <p class="t-caption t-muted">{{ $summary['latest']->priceDateForDisplay() }}</p>
                    </div>
                    @if ($summary['change'] !== null)
                        <div class="card stat">
                            <h3 class="t-caption t-muted">{{ __('Change in this period') }}</h3>
                            <p class="stat__value">{{ CropListing::localiseDigits('৳ '.$summary['change']) }}</p>
                            {{-- Direction as text (sign) and icon, never colour alone: a rise is good for a seller, not for a buyer. --}}
                            <p><x-ui.badge tone="neutral" :icon="['up' => 'trending-up', 'down' => 'chevron-down', 'same' => 'minus'][$summary['direction']]">{{ CropListing::localiseDigits($summary['percent'].'%') }}</x-ui.badge></p>
                            <p class="t-caption t-muted">{{ __('From :first to :latest', ['first' => $summary['first']->priceDateForDisplay(), 'latest' => $summary['latest']->priceDateForDisplay()]) }}</p>
                        </div>
                    @endif
                    <div class="card stat">
                        <h3 class="t-caption t-muted">{{ __('Lowest price') }}</h3>
                        <p class="stat__value"><x-ui.price :amount="$summary['lowest']->unit_price" :decimals="2" :unit="$unit" /></p>
                        <p class="t-caption t-muted">{{ $summary['lowest']->priceDateForDisplay() }}</p>
                    </div>
                    <div class="card stat">
                        <h3 class="t-caption t-muted">{{ __('Highest price') }}</h3>
                        <p class="stat__value"><x-ui.price :amount="$summary['highest']->unit_price" :decimals="2" :unit="$unit" /></p>
                        <p class="t-caption t-muted">{{ $summary['highest']->priceDateForDisplay() }}</p>
                    </div>
                    <div class="card stat">
                        <h3 class="t-caption t-muted">{{ __('Average price') }}</h3>
                        <p class="stat__value"><x-ui.price :amount="$summary['average']" :decimals="2" :unit="$unit" /></p>
                        <p class="t-caption t-muted">{{ __('Average of the daily prices below') }}</p>
                    </div>
                </div>

                @if ($chart)
                    @include('market-prices._trend-chart', [
                        'title' => __(':item at :market', ['item' => $itemName, 'market' => $market->displayName()]).', '.$typeName.', '.$periods[$days],
                    ])
                @endif

                <div class="table-wrap">
                    <table class="table trend-table">
                        <caption class="visually-hidden">{{ __('Saved price for each day, newest first') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Date') }}</th>
                                <th scope="col" class="num">{{ __('Price') }}</th>
                                @if ($intraday)<th scope="col">{{ __('Time of day') }}</th>@endif
                                <th scope="col">{{ __('Lowest and highest that day') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($trend['days']->reverse() as $day)
                                <tr>
                                    <td class="t-num">{{ $day['price']->priceDateForDisplay() }}</td>
                                    <td class="num"><x-ui.price :amount="$day['price']->unit_price" :decimals="2" :unit="$unit" /></td>
                                    @if ($intraday)<td>{{ $day['price']->sessionLabel() }}</td>@endif
                                    <td class="t-num">
                                        @if ($day['entries'] > 1)
                                            <x-ui.price :amount="$day['low']" :decimals="2" /> – <x-ui.price :amount="$day['high']" :decimals="2" />
                                        @else
                                            <span class="t-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="t-caption t-muted">
                    {{ __('Each day shows the last price recorded that day. Days without a saved price are not listed. Past prices do not tell you what tomorrow’s price will be.') }}
                </p>
            </section>
        @endif
        </div>
    </div>
</x-layouts.app>
