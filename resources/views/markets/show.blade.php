{{--
    One market (route markets.show). F12. Controller: MarketLocationController@show.
    Where the market is, and, when the visitor's location is in the URL (from markets.index), the road distance,
    the driving time on clear roads and the journey time with typical traffic. Links to the market's F11 prices
    and to OpenStreetMap (an outside website) for the map and directions. Nothing about the visitor is stored.
    $specials: special products seen at this market in the last 30 days (issue #71).
--}}
@use('App\Models\CropListing')
@use('App\Services\MarketDistanceService', 'Distance')
@php
    $back = $coordinates ? ['lat' => $coordinates[0], 'lng' => $coordinates[1], 'place' => $placeName, 'day' => $form['day'], 'time' => $form['time']] : [];
@endphp
<x-layouts.app :title="$market->displayName()" :description="__('Where :market is, and how far it is from you.', ['market' => $market->displayName()])">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/markets.css').'?v='.@filemtime(public_path('css/markets.css')) }}">
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="$market->displayName()" :subtitle="$market->upazila.', '.$market->district">
            <x-slot:breadcrumbs>
                <a href="{{ route('markets.index', $back) }}">{{ __('Nearby markets') }}</a>
            </x-slot:breadcrumbs>
        </x-ui.page-header>

        <div class="grid-2">
            <x-ui.card class="stack">
                <h2 class="t-title-3">{{ __('Where it is') }}</h2>
                <dl class="stack stack-sm">
                    <div class="cluster cluster--between"><dt class="t-muted">{{ __('Upazila') }}</dt><dd>{{ $market->upazila }}</dd></div>
                    <div class="cluster cluster--between"><dt class="t-muted">{{ __('District') }}</dt><dd>{{ $market->district }}</dd></div>
                </dl>
                @if ($market->hasLocation())
                    <div class="cluster">
                        <x-ui.button size="md" variant="secondary" icon="external-link" :href="$market->openStreetMapUrl()" target="_blank" rel="noopener">{{ __('See on OpenStreetMap') }}</x-ui.button>
                        @if ($distance && $distance['by_road'])
                            <x-ui.button size="md" variant="secondary" icon="truck" target="_blank" rel="noopener"
                                :href="'https://www.openstreetmap.org/directions?'.http_build_query(['engine' => 'fossgis_osrm_car', 'route' => $coordinates[0].','.$coordinates[1].';'.$market->latitude.','.$market->longitude])">{{ __('Directions on OpenStreetMap') }}</x-ui.button>
                        @endif
                    </div>
                @else
                    <p class="t-callout t-muted">{{ __('This market’s location has not been added yet, so its distance cannot be shown.') }}</p>
                @endif
            </x-ui.card>

            <x-ui.card class="stack">
                <h2 class="t-title-3">{{ __('How far is it?') }}</h2>
                @if ($distance)
                    <p class="t-callout t-muted">{{ __('From :place', ['place' => $placeName ?? __('your location')]) }}</p>
                    @if ($distance['by_road'])
                        <dl class="stack stack-sm">
                            <div class="cluster cluster--between"><dt class="t-muted">{{ __('Distance by road') }}</dt><dd class="t-body-strong">{{ Distance::formatKm($distance['km']) }}</dd></div>
                            <div class="cluster cluster--between"><dt class="t-muted">{{ __('Driving time on clear roads') }}</dt><dd>{{ Distance::formatMinutes($distance['clear_minutes']) }}</dd></div>
                            <div class="cluster cluster--between">
                                <dt class="t-muted">{{ __('Journey time in typical traffic') }}</dt>
                                <dd class="t-body-strong">{{ __('about :time', ['time' => Distance::formatMinutes($distance['traffic_minutes'])]) }}</dd>
                            </div>
                        </dl>
                        <p class="t-caption t-muted">
                            {{ __('Leaving :day at :time: :period (journey time × :multiplier). It is an estimate: real traffic, weather and your vehicle change it.', [
                                'day' => $form['day'] === 'tomorrow' ? __('tomorrow') : __('today'),
                                'time' => CropListing::localiseDigits($departure->format('H:i')),
                                'period' => Distance::periodLabels()[$distance['period']],
                                'multiplier' => CropListing::localiseDigits((string) $distance['multiplier']),
                            ]) }}
                        </p>
                    @else
                        <dl class="stack stack-sm">
                            <div class="cluster cluster--between"><dt class="t-muted">{{ __('Straight-line distance') }}</dt><dd class="t-body-strong">{{ Distance::formatKm($distance['km']) }}</dd></div>
                        </dl>
                        <x-ui.alert tone="warning">{{ __('The road distance is not available right now. The real journey is longer than a straight line.') }}</x-ui.alert>
                    @endif
                @elseif ($market->hasLocation())
                    <p class="t-callout t-muted">{{ __('Set your location to see the road distance and journey time.') }}</p>
                    <div><x-ui.button size="md" icon="map-pin" :href="route('markets.index')">{{ __('Set my location') }}</x-ui.button></div>
                @else
                    <p class="t-callout t-muted">{{ __('Not available for this market yet.') }}</p>
                @endif
            </x-ui.card>
        </div>

        <x-ui.card class="stack mt-6">
            <h2 class="t-title-3">{{ __('Prices at this market') }}</h2>
            <p class="t-callout t-muted">{{ __('Today’s prices, yesterday’s prices and tomorrow’s estimates recorded by market price contributors.') }}</p>
            {{-- What the market trades: product groups with actual prices recorded here in the last 30 days (F11). --}}
            @if ($groups !== [])
                <div class="stack stack-sm">
                    <p class="t-body-strong">{{ __('Prices recorded here in the last 30 days') }}</p>
                    <nav class="cluster" aria-label="{{ __('Prices recorded here in the last 30 days') }}">
                        @foreach ($groups as $code)
                            <x-ui.chip :href="route('market-prices.index', ['market' => $market->id, 'group' => $code])">{{ \App\Models\MarketPrice::groupLabels()[$code] }}</x-ui.chip>
                        @endforeach
                    </nav>
                </div>
            @else
                <p class="t-callout">{{ __('No prices have been recorded here in the last 30 days.') }}</p>
            @endif
            <div><x-ui.button size="md" icon="trending-up" :href="route('market-prices.index', ['market' => $market->id])">{{ __('See prices at this market') }}</x-ui.button></div>
        </x-ui.card>

        {{-- Special products seen at this market in the last 30 days (issue #71). --}}
        @if ($specials->isNotEmpty())
            <section class="stack stack-sm mt-6" aria-labelledby="specials-title">
                <h2 class="t-title-3" id="specials-title">{{ __('Special products at this market') }}</h2>
                <p class="t-callout t-muted">{{ __('Unusual products contributors saw here in the last :days days.', ['days' => \App\Models\SpecialProduct::MARKET_PAGE_DAYS]) }}</p>
                @include('special-products._cards')
            </section>
        @endif

        @if ($distance)
            @include('markets._attribution')
        @endif
    </div>
</x-layouts.app>
