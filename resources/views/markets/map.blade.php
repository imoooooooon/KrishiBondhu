{{--
    Market map (route markets.map). F12. Controller: MarketLocationController@map.
    Every market with a location is a pin (Leaflet, stored in public/vendor/leaflet; map pictures from OpenStreetMap,
    loaded by the browser). Clicking the map, or "Use my location", drops the visitor's pin; "Find markets near
    here" then opens markets.index from that point. The chips filter the pins by product group, like the list.
    Without JavaScript there is no map: the same markets are listed, with a link to the place search.
    The pins are data in an escaped attribute (data-markets), read by public/js/markets-map.js.
--}}
@use('App\Models\MarketPrice')
@php
    $chipLink = fn (?string $code) => route('markets.map', array_filter(['group' => $code] + ($coordinates ? ['lat' => $coordinates[0], 'lng' => $coordinates[1]] : [])));
@endphp
<x-layouts.app :title="__('Market map')" :description="__('A map of local markets in Bangladesh. Choose your location on the map to find the markets near you.')">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
        <link rel="stylesheet" href="{{ asset('css/markets.css').'?v='.@filemtime(public_path('css/markets.css')) }}">
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Market map')"
            :subtitle="__('Every market with a known location. Click the map where you are, or use your location, then find the markets near that point.')">
            <x-slot:actions>
                <x-ui.button size="md" variant="secondary" icon="list" :href="route('markets.index', array_filter(['group' => $group] + ($coordinates ? ['lat' => $coordinates[0], 'lng' => $coordinates[1]] : [])))">{{ __('Nearby markets') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <nav class="cluster mb-4" aria-label="{{ __('Markets that trade') }}">
            <x-ui.chip :href="$chipLink(null)" :selected="$group === null">{{ __('All markets') }}</x-ui.chip>
            @foreach (MarketPrice::groupLabels() as $code => $label)
                <x-ui.chip :href="$chipLink($code)" :selected="$group === $code">{{ $label }}</x-ui.chip>
            @endforeach
        </nav>

        @if ($group && $markets->isEmpty())
            @include('markets._no-trading-markets')
        @endif

        <div class="stack js-only">
            <div class="markets-map" role="region" aria-label="{{ __('Map of markets') }}" data-market-map
                data-markets="{{ json_encode($pins) }}"
                data-near-url="{{ route('markets.index', array_filter(['group' => $group])) }}"
                @if ($coordinates) data-you-lat="{{ $coordinates[0] }}" data-you-lng="{{ $coordinates[1] }}" @endif
                data-you-label="{{ __('Your location') }}"></div>

            <div class="card cluster cluster--between">
                <p class="t-callout" data-map-status aria-live="polite"
                    data-chosen="{{ __('Your location is set. Click the map again to move it.') }}"
                    data-finding="{{ __('Finding your location…') }}"
                    data-denied="{{ __('Location permission was refused. Click the map where you are instead.') }}"
                    data-failed="{{ __('Your location could not be found. Check that location is turned on for this browser (on a Mac: System Settings → Privacy & Security → Location Services), or click the map where you are instead.') }}"
                    data-unsupported="{{ __('This browser cannot share your location. Click the map where you are instead.') }}">{{ __('Click the map where you are.') }}</p>
                <div class="cluster">
                    <x-ui.button size="md" variant="secondary" icon="map-pin" data-map-locate>{{ __('Use my location') }}</x-ui.button>
                    <x-ui.button size="md" icon="search" :href="route('markets.index')" data-map-near hidden>{{ __('Find markets near here') }}</x-ui.button>
                </div>
            </div>
            <p class="t-caption t-muted">{{ __('Under each pin: the products with prices recorded there in the last 30 days.') }}</p>
        </div>

        {{-- Without JavaScript: the same markets as a list, and the typed place search. --}}
        <section class="stack markets-no-js" aria-labelledby="no-map-title">
            <x-ui.alert tone="info" :title="__('The map needs JavaScript')">
                {{ __('You can still find the markets near you by typing your place.') }}
                <a href="{{ route('markets.index', array_filter(['group' => $group])) }}">{{ __('Find nearby markets') }}</a>
            </x-ui.alert>
            <h2 class="t-title-3" id="no-map-title">{{ __('Markets on the map') }}</h2>
            <div class="list-group">
                @foreach ($markets as $market)
                    <x-ui.list-row icon="store" :title="$market->displayName()" :subtitle="$market->upazila.', '.$market->district" :href="route('markets.show', $market)" />
                @endforeach
            </div>
        </section>
    </div>

    <x-slot:scripts>
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}" defer></script>
        <script src="{{ asset('js/markets-map.js').'?v='.@filemtime(public_path('js/markets-map.js')) }}" defer></script>
    </x-slot:scripts>
</x-layouts.app>
