{{--
    Market price comparison (route market-prices.compare, public). F13. Controller: PriceComparisonController@index.
    The visitor chooses a product, sell or buy, and (optionally) wholesale or retail. The page ranks that product's
    latest actual price at each market: selling = highest first, buying = cheapest first. Retail and wholesale are
    never mixed. The ranking comes from MarketPriceService::comparison(); this view only formats it.
    Contributors' names and notes are never shown. The form is a plain GET form: it works without JavaScript and a
    comparison can be shared.

    $item, $itemName: the chosen product (null = nothing chosen yet). $mode: sell|buy. $type: wholesale|retail in use.
    $typeChosen: the type the visitor picked, or null for "the usual one". $comparison: null, or
    ['ranked' => prices, 'older' => prices, 'recent' => bool,
    'gaps' => [['amount', 'percent', 'best', 'highest', 'lowest'], ...] in ranked order] (see the service).
    Ranked rows show a Highest / Lowest badge (only when the prices differ) and how far they are from the best price.
    Each market links to its page (F12) and to this product's price history (F11) and price trend (F14) there.

    Location and transport: the visitor's location is typed (F12's place search), pinned on the map or the browser's
    own. Without one, public/js/price-compare.js asks the browser once per visit (only when a product is chosen); if
    that is refused or fails, the prices still show. With a location, $transport (MarketPriceService::afterTransport)
    adds the road distance, the journey time leaving now, and the total after transport for $quantity units
    (wholesale: goods at $rate Taka per tonne per km + the person one way at $travel Taka per km; retail: the person
    there and back), and the rows follow $transport['order']: most profitable first. Without a location they stay in
    price order. Retail above 20 units ($overRetailLimit) gets no transport figures, only a way to compare wholesale.
    Nothing about the location is stored. Compare, place choices and the type buttons land on #results.
    $coordinates, $placeName, $query, $choices, $searchFailed: from PlaceSearchService::locate. $placeBox: the place box.
--}}
@use('App\Models\MarketPrice')
@use('App\Models\CropListing')
@use('App\Services\MarketPriceService')
@use('App\Services\MarketDistanceService', 'Distance')
@php
    $typeName = mb_strtolower(MarketPrice::typeLabels()[$type]);
    $intraday = $item !== null && MarketPrice::changesDuringDay($item);
    $ranked = $comparison['ranked'] ?? collect();
    $older = $comparison['older'] ?? collect();
    $recentDays = CropListing::localiseDigits((string) MarketPriceService::COMPARISON_RECENT_DAYS);
    $history = fn ($price) => route('market-prices.index', ['item' => $price->item_code, 'market' => $price->market_id, 'type' => $price->price_type]);
    $trend = fn ($price) => route('market-prices.trends', ['item' => $price->item_code, 'market' => $price->market_id, 'type' => $price->price_type]);
    $unitName = $item ? MarketPrice::unitName(MarketPrice::ITEMS[$item][1]) : '';
    $money = fn (string $amount) => CropListing::localiseDigits('৳ '.number_format((float) ltrim($amount, '-'), 2));
    $choiceLink = fn (array $place) => route('market-prices.compare', array_filter(['item' => $item, 'mode' => $mode, 'type' => $typeChosen,
        'quantity' => $quantityTyped, 'rate' => $rate, 'travel' => $travel, 'lat' => $place['latitude'], 'lng' => $place['longitude'], 'place' => $place['label']])).'#results';
    // The same comparison with the other price type (keeps the location and costs; a retail quantity is not carried to wholesale's default).
    $otherType = fn (string $toType) => route('market-prices.compare', array_filter(['item' => $item, 'mode' => $mode, 'type' => $toType,
        'quantity' => $quantityTyped, 'rate' => $rate, 'travel' => $travel, 'lat' => $coordinates[0] ?? null, 'lng' => $coordinates[1] ?? null, 'place' => $placeName])).'#results';
    // With transport figures, the rows are most profitable first; otherwise in price order.
    $rowOrder = $transport['order'] ?? array_keys($ranked->all());
    // Ask the browser for the visitor's location only when it would be used and nothing else was chosen.
    $autoLocate = $item !== null && $coordinates === null && $query === null && ! $errors->any();
@endphp
<x-layouts.app :title="__('Compare market prices')" :description="__('Compare the latest price of a farm product at every market: where to sell for the most, or buy for the least.')">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
        <link rel="stylesheet" href="{{ asset('css/markets.css').'?v='.@filemtime(public_path('css/markets.css')) }}">
    </x-slot:head>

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

        <form method="GET" action="{{ route('market-prices.compare') }}#results" class="card stack mb-6" role="search" aria-label="{{ __('Compare market prices') }}"
            data-compare-form @if ($autoLocate) data-auto-locate @endif>
            <div class="grid">
                <x-ui.select name="item" :label="__('Product')" :value="$item ?? ''" :options="MarketPrice::itemOptions()" :keywords="MarketPrice::itemSearchWords()" :placeholder="__('Choose a product')" required />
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

            {{-- Where the visitor starts from (F12's location fields), and the load, for the "after transport" column. --}}
            <fieldset class="fieldset stack">
                <legend class="field__label">{{ __('Your location and load') }}</legend>
                @if ($coordinates)
                    <input type="hidden" name="lat" value="{{ $coordinates[0] }}" data-location-lat>
                    <input type="hidden" name="lng" value="{{ $coordinates[1] }}" data-location-lng>
                    <input type="hidden" name="place" value="{{ $placeName }}" data-location-place>
                @else
                    <input type="hidden" name="lat" value="" data-location-lat disabled>
                    <input type="hidden" name="lng" value="" data-location-lng disabled>
                    <input type="hidden" name="place" value="" data-location-place disabled>
                @endif
                <x-ui.field name="q" type="search" :label="__('Your location')" :value="$placeBox" autocomplete="off" spellcheck="false"
                    :hint="__('Type a village, upazila or town, use your current location, or pin it on the map. Used to work out the trip to each market.')" data-location-query />
                <div class="cluster js-only">
                    <x-ui.button size="md" variant="secondary" icon="map-pin" data-use-location>{{ __('Use my current location') }}</x-ui.button>
                </div>
                <p class="t-callout" data-location-status aria-live="polite" hidden
                    data-finding="{{ __('Finding your location…') }}"
                    data-denied="{{ __('Location permission was refused. Type your place or pin it on the map instead.') }}"
                    data-failed="{{ __('Your location could not be found. Type your place or pin it on the map instead.') }}"
                    data-unsupported="{{ __('This browser cannot share your location. Type your place or pin it on the map instead.') }}"
                    data-pinned="{{ __('Your pin is set. Press Compare to use it.') }}"></p>
                <details class="js-only" data-compare-map-box>
                    <summary>{{ __('Pin my location on the map') }}</summary>
                    <div class="markets-map mt-4" role="region" aria-label="{{ __('Map: click where you are') }}" data-compare-map
                        @if ($coordinates) data-you-lat="{{ $coordinates[0] }}" data-you-lng="{{ $coordinates[1] }}" @endif
                        data-you-label="{{ __('Your location') }}"></div>
                    <p class="t-caption t-muted">{{ __('Click the map where you are.') }}</p>
                </details>
                <div class="grid">
                    <x-ui.field name="quantity" type="text" inputmode="decimal" :label="__('How much (:unit)', ['unit' => $unitName ?: __('product unit')])"
                        :value="$quantityTyped" :placeholder="CropListing::localiseDigits($quantity)"
                        :hint="__('Empty: 100 for wholesale, 10 for retail. Retail is for up to 20.')" />
                    <x-ui.field name="rate" type="text" inputmode="decimal" :label="__('Goods transport (৳ per tonne per km)')" :value="$rate"
                        :hint="__('Wholesale only: carrying the goods one way. An estimate: change it to what you pay.')" />
                    <x-ui.field name="travel" type="text" inputmode="decimal" :label="__('Your own travel cost (৳ per km)')" :value="$travel"
                        :hint="__('Wholesale: one way. Retail: there and back.')" />
                </div>
            </fieldset>

            <div class="cluster">
                <x-ui.button type="submit" size="md" icon="scale">{{ __('Compare') }}</x-ui.button>
            </div>
        </form>

        @if ($searchFailed)
            <x-ui.alert tone="warning" class="mb-6" :title="__('Place search is not available right now')">
                {{ __('Please try again in a minute, or use your current location or the map.') }}
            </x-ui.alert>
        @elseif ($choices !== null && $choices === [])
            <x-ui.alert tone="warning" class="mb-6" :title="__('No place found')">
                {{ __('No place in Bangladesh matched “:place”. Check the spelling, or add the upazila or district.', ['place' => $query]) }}
            </x-ui.alert>
        @elseif ($choices)
            <section class="card stack stack-sm mb-6" aria-labelledby="choices-title">
                <h2 class="t-title-3" id="choices-title">{{ __('Which place do you mean?') }}</h2>
                <div class="list-group">
                    @foreach ($choices as $place)
                        <x-ui.list-row icon="map-pin" :title="$place['label']" :href="$choiceLink($place)" />
                    @endforeach
                </div>
            </section>
        @endif

        <div id="results" class="compare-results">
        @if ($comparison === null)
            <x-ui.empty-state icon="scale" :title="__('Choose a product to compare')"
                :description="__('You will see its latest price at every market. Selling? The market that pays the most comes first. Buying? The cheapest comes first.')" />
        @elseif ($ranked->isEmpty())
            <x-ui.empty-state icon="trending-up" :title="__('No :type prices for :item yet', ['type' => $typeName, 'item' => $itemName])"
                :description="__('Prices appear here as soon as a market price contributor records them.')">
                <x-ui.button size="md" variant="secondary"
                    :href="$otherType($type === 'retail' ? 'wholesale' : 'retail')">
                    {{ $type === 'retail' ? __('Compare wholesale prices instead') : __('Compare retail prices instead') }}
                </x-ui.button>
            </x-ui.empty-state>
        @else
            <section class="stack" aria-labelledby="ranking-title">
                <h2 class="t-title-2" id="ranking-title">
                    @if ($transport)
                        {{ $mode === 'sell'
                            ? __(':item: where to sell (:type, most profitable after transport first)', ['item' => $itemName, 'type' => $typeName])
                            : __(':item: where to buy (:type, most profitable after transport first)', ['item' => $itemName, 'type' => $typeName]) }}
                    @else
                        {{ $mode === 'sell'
                            ? __(':item: where to sell (:type prices, highest first)', ['item' => $itemName, 'type' => $typeName])
                            : __(':item: where to buy (:type prices, cheapest first)', ['item' => $itemName, 'type' => $typeName]) }}
                    @endif
                </h2>

                @unless ($comparison['recent'])
                    <x-ui.alert tone="warning" :title="__('No market has a price from the last :days days', ['days' => $recentDays])">
                        {{ __('These are the latest prices recorded at each market. Check how old each one is: prices may have changed since.') }}
                    </x-ui.alert>
                @endunless

                @if ($ranked->count() === 1)
                    <x-ui.alert tone="info">{{ __('Only one market has a price, so there is nothing to compare it with yet.') }}</x-ui.alert>
                @endif

                @if ($overRetailLimit)
                    <x-ui.alert tone="warning" :title="__('Retail is for up to :max :unit', ['max' => CropListing::localiseDigits(MarketPriceService::COMPARISON_RETAIL_MAX_QUANTITY), 'unit' => $unitName])">
                        <p>{{ __('For :quantity :unit, compare wholesale prices: the transport is worked out for goods, not only your own trip.', ['quantity' => CropListing::localiseDigits($quantity), 'unit' => $unitName]) }}</p>
                        <x-ui.button size="md" variant="secondary" class="mt-4" :href="$otherType('wholesale')">{{ __('Compare wholesale prices instead') }}</x-ui.button>
                    </x-ui.alert>
                @elseif ($transport)
                    <p class="t-callout t-muted markets-inline-icon">
                        <x-ui.icon name="truck" size="16" />
                        @php
                            $explain = [
                                'place' => $placeName ?? __('your location'),
                                'period' => Distance::periodLabels()[$transport['period']],
                                'quantity' => CropListing::localiseDigits($quantity),
                                'unit' => $unitName,
                                'rate' => CropListing::localiseDigits($rate),
                                'travel' => CropListing::localiseDigits($travel),
                            ];
                        @endphp
                        {{ __('From :place, leaving now (:period).', $explain) }}
                        {{ $type === 'wholesale'
                            ? __('Transport for :quantity :unit: the goods one way at ৳ :rate per tonne per km, plus your own trip one way at ৳ :travel per km.', $explain)
                            : __('Transport: your own trip there and back at ৳ :travel per km.', $explain) }}
                        {{ $mode === 'sell' ? __('It is taken off what the market pays.') : __('It is added to what you pay.') }}
                    </p>
                    @unless ($transport['by_road'])
                        <x-ui.alert tone="warning" :title="__('Road distances are not available right now')">
                            {{ __('These are straight-line distances, which are shorter than the real journey. Please try again later for road distances and journey times.') }}
                        </x-ui.alert>
                    @endunless
                @elseif ($coordinates === null)
                    <x-ui.alert tone="info">{{ __('Add your location above to see the distance to each market and which one is most profitable after transport.') }}</x-ui.alert>
                @endif

                <div class="table-wrap">
                    <table class="table">
                        <caption class="visually-hidden">{{ __('Latest :type price of :item at each market', ['type' => $typeName, 'item' => $itemName]) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col" class="num">{{ __('Rank') }}</th>
                                <th scope="col">{{ __('Market') }}</th>
                                <th scope="col" class="num">{{ __('Price') }}</th>
                                <th scope="col">{{ __('Compared with the best') }}</th>
                                @if ($transport)
                                    <th scope="col">{{ __('Distance and journey') }}</th>
                                    <th scope="col" class="num">{{ __('After transport (:quantity :unit)', ['quantity' => CropListing::localiseDigits($quantity), 'unit' => $unitName]) }}</th>
                                @endif
                                <th scope="col">{{ __('Price type') }}</th>
                                <th scope="col">{{ __('Last updated') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rowOrder as $position => $index)
                                @php
                                    $price = $ranked[$index];
                                    $gap = $comparison['gaps'][$index];
                                @endphp
                                <tr>
                                    <td class="num t-num">{{ CropListing::localiseDigits((string) ($position + 1)) }}</td>
                                    <th scope="row">
                                        <a href="{{ route('markets.show', $price->market_id) }}">{{ $price->market->label() }}</a>
                                        <span class="t-caption"><br><a href="{{ $history($price) }}">{{ __('Price history here') }}</a> · <a href="{{ $trend($price) }}">{{ __('Price trend') }}<span class="visually-hidden">: {{ $price->market->displayName() }}</span></a></span>
                                    </th>
                                    <td class="num">
                                        <x-ui.price :amount="$price->unit_price" :decimals="2" :unit="$price->unitLabel()" />
                                        @if ($gap['highest'])
                                            <br><x-ui.badge icon="trending-up">{{ __('Highest') }}</x-ui.badge>
                                        @elseif ($gap['lowest'])
                                            <br><x-ui.badge icon="chevron-down">{{ __('Lowest') }}</x-ui.badge>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($gap['best'])
                                            <x-ui.badge tone="success" icon="circle-check">{{ __('Best price') }}</x-ui.badge>
                                        @else
                                            {{ CropListing::localiseDigits($mode === 'sell'
                                                ? __('৳ :amount less (:percent%)', ['amount' => $gap['amount'], 'percent' => $gap['percent']])
                                                : __('৳ :amount more (:percent%)', ['amount' => $gap['amount'], 'percent' => $gap['percent']])) }}
                                        @endif
                                    </td>
                                    @if ($transport)
                                        @php $trip = $transport['rows'][$index]; @endphp
                                        <td>
                                            @if ($trip['km'] === null)
                                                <span class="t-muted">{{ __('Location of this market not known') }}</span>
                                            @else
                                                <span class="t-num">{{ Distance::formatKm((float) $trip['km']) }}</span>
                                                <span class="t-caption t-muted"><br>{{ $trip['by_road'] ? __('about :time', ['time' => Distance::formatMinutes($trip['minutes'])]) : __('straight line') }}</span>
                                            @endif
                                        </td>
                                        <td class="num">
                                            @if ($trip['total'] === null)
                                                <span class="t-muted">—</span>
                                            @else
                                                <span class="t-body-strong">{{ $mode === 'sell'
                                                    ? ($trip['loss'] ? __('Loss: :amount', ['amount' => $money($trip['total'])]) : __('You get :amount', ['amount' => $money($trip['total'])]))
                                                    : __('You pay :amount', ['amount' => $money($trip['total'])]) }}</span>
                                                <span class="t-caption t-muted"><br>{{ $type === 'wholesale'
                                                    ? __('Transport :amount (goods :goods + your trip :trip)', ['amount' => $money($trip['transport']), 'goods' => $money($trip['goods_cost']), 'trip' => $money($trip['travel_cost'])])
                                                    : __('Transport :amount (your trip there and back)', ['amount' => $money($trip['transport'])]) }}</span>
                                                @if ($trip['best'])
                                                    <br><x-ui.badge tone="harvest" icon="star">{{ __('Most profitable') }}</x-ui.badge>
                                                @endif
                                            @endif
                                        </td>
                                    @endif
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
                @if ($transport)
                    @include('markets._attribution')
                @endif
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
                                        <th scope="row">
                                            <a href="{{ route('markets.show', $price->market_id) }}">{{ $price->market->label() }}</a>
                                            <span class="t-caption"><br><a href="{{ $history($price) }}">{{ __('Price history here') }}</a> · <a href="{{ $trend($price) }}">{{ __('Price trend') }}<span class="visually-hidden">: {{ $price->market->displayName() }}</span></a></span>
                                        </th>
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
    </div>

    <x-slot:scripts>
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}" defer></script>
        <script src="{{ asset('js/price-compare.js').'?v='.@filemtime(public_path('js/price-compare.js')) }}" defer></script>
    </x-slot:scripts>
</x-layouts.app>
