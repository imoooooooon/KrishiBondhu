{{--
    Nearby markets (route markets.index). F12. Controller: MarketLocationController@index.
    The visitor sets a location (typed place, or "Use my location" with JavaScript) and a departure time; markets are
    listed nearest first with the road distance and the journey time with typical traffic. Without a location, every
    market is listed. The numbers come from MarketDistanceService; this view only formats them.
    The form is a plain GET form, so it works without JavaScript and a result can be shared. Nothing is stored.
    Under each market: the product groups with F11 prices recorded there in the last 30 days ($traded); the
    "Markets that trade" filter keeps only the markets with that group.
--}}
@use('App\Models\CropListing')
@use('App\Models\MarketPrice')
@use('App\Services\MarketDistanceService', 'Distance')
@php
    $groupLabels = MarketPrice::groupLabels();
    // "Tejgaon, Dhaka · Vegetables, Fish": where the market is and what it trades (recent F11 prices).
    $subtitle = fn ($market) => implode(' · ', array_filter([
        $market->upazila.', '.$market->district,
        implode(', ', array_map(fn ($code) => $groupLabels[$code], $traded[$market->id] ?? [])),
    ]));
    // Carries the visitor's location and departure to a market's page, so it shows the same distance.
    $carry = $coordinates ? ['lat' => $coordinates[0], 'lng' => $coordinates[1], 'place' => $placeName, 'day' => $form['day'], 'time' => $form['time']] : [];
    $choiceLink = fn (array $place) => route('markets.index', ['lat' => $place['latitude'], 'lng' => $place['longitude'], 'place' => $place['label'], 'day' => $form['day'], 'time' => $form['time'], 'sort' => $form['sort'], 'group' => $group]);
@endphp
<x-layouts.app :title="__('Nearby markets')" :description="__('Find local markets near you, with the road distance and the journey time in typical traffic.')">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/markets.css').'?v='.@filemtime(public_path('css/markets.css')) }}">
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Nearby markets')"
            :subtitle="__('Set where you are and when you will leave. Markets are listed nearest first, with the distance by road and the journey time in typical traffic.')">
            <x-slot:actions>
                <x-ui.button size="md" variant="secondary" icon="map" :href="route('markets.map', array_filter(['group' => $group] + ($coordinates ? ['lat' => $coordinates[0], 'lng' => $coordinates[1]] : [])))">{{ __('Map') }}</x-ui.button>
                <x-ui.button size="md" variant="secondary" icon="trending-up" :href="route('market-prices.index')">{{ __('Market prices') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        @if ($errors->any())
            <x-ui.alert tone="danger" class="mb-6" :title="__('Please check your location')" role="alert">
                {{ $errors->first() }}
            </x-ui.alert>
        @endif

        <form method="GET" action="{{ route('markets.index') }}" class="card stack mb-6" role="search" aria-label="{{ __('Your location') }}" data-location-form>
            @if ($coordinates)
                <input type="hidden" name="lat" value="{{ $coordinates[0] }}" data-location-lat>
                <input type="hidden" name="lng" value="{{ $coordinates[1] }}" data-location-lng>
                <input type="hidden" name="place" value="{{ $placeName }}" data-location-place>
            @else
                <input type="hidden" name="lat" value="" data-location-lat disabled>
                <input type="hidden" name="lng" value="" data-location-lng disabled>
                <input type="hidden" name="place" value="" data-location-place disabled>
            @endif

            <h2 class="t-title-3">{{ __('Where are you?') }}</h2>
            {{-- spellcheck off: place names (Karwan, Mohasthan) are not dictionary words. --}}
            <x-ui.field name="q" type="search" :label="__('Type a place')" :value="$form['q']" autocomplete="off" spellcheck="false"
                :hint="__('A village, union, upazila or town in Bangladesh, in Bangla or English. Example: Shibganj, Bogura')" data-location-query />
            <div class="cluster">
                <x-ui.button type="submit" size="md" icon="search">{{ __('Find nearby markets') }}</x-ui.button>
                <x-ui.button size="md" variant="secondary" icon="map-pin" class="js-only" data-use-location>{{ __('Use my location') }}</x-ui.button>
            </div>
            <p class="t-callout" data-location-status aria-live="polite" hidden
                data-finding="{{ __('Finding your location…') }}"
                data-denied="{{ __('Location permission was refused. Type your place instead.') }}"
                data-failed="{{ __('Your location could not be found. Check that location is turned on for this browser (on a Mac: System Settings → Privacy & Security → Location Services), or type your place instead.') }}"
                data-unsupported="{{ __('This browser cannot share your location. Type your place instead.') }}"></p>

            <div class="grid markets-departure">
                <x-ui.select name="day" :label="__('When will you leave?')" :value="$form['day']" :options="['today' => __('Today'), 'tomorrow' => __('Tomorrow')]" />
                <x-ui.field name="time" type="time" :label="__('Departure time')" :value="$form['time']" />
                <x-ui.select name="sort" :label="__('Order')" :value="$form['sort']" :options="['distance' => __('Nearest by road'), 'time' => __('Shortest journey')]" />
                <x-ui.select name="group" :label="__('Markets that trade')" :value="$group ?? ''" :options="['' => __('All products')] + $groupLabels" />
            </div>
        </form>

        @if ($searchFailed)
            <x-ui.alert tone="warning" class="mb-6" :title="__('Place search is not available right now')">
                {{ __('Please try again in a minute, or press “Use my location”.') }}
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

        @if ($nearby)
            <section class="stack" aria-labelledby="nearby-title">
                <div class="stack stack-sm">
                    <h2 class="t-title-2" id="nearby-title">{{ __('Markets near :place', ['place' => $placeName ?? __('your location')]) }}</h2>
                    <p class="t-callout t-muted markets-inline-icon">
                        <x-ui.icon name="clock" size="16" />
                        {{ __('Leaving :day at :time: :period (journey time × :multiplier).', [
                            'day' => $form['day'] === 'tomorrow' ? __('tomorrow') : __('today'),
                            'time' => CropListing::localiseDigits($departure->format('H:i')),
                            'period' => Distance::periodLabels()[$nearby['period']],
                            'multiplier' => CropListing::localiseDigits((string) $nearby['multiplier']),
                        ]) }}
                    </p>
                </div>

                @unless ($nearby['by_road'])
                    <x-ui.alert tone="warning" :title="__('Road distances are not available right now')">
                        {{ __('These are straight-line distances, which are shorter than the real journey. Please try again later for road distances and journey times.') }}
                    </x-ui.alert>
                @endunless

                @if ($nearby['rows']->isEmpty() && $group)
                    @include('markets._no-trading-markets')
                @elseif ($nearby['rows']->isEmpty())
                    <x-ui.empty-state icon="store" :title="__('No market locations yet')" :description="__('Markets appear here once their location has been added.')" />
                @else
                    <div class="list-group">
                        @foreach ($nearby['rows'] as $row)
                            <x-ui.list-row icon="store" :title="$row['market']->displayName()" :subtitle="$subtitle($row['market'])"
                                :href="route('markets.show', ['market' => $row['market']] + $carry)">
                                @include('markets._distance', ['row' => $row])
                            </x-ui.list-row>
                        @endforeach
                    </div>
                @endif

                <p class="t-caption t-muted">{{ __('Under each market: the products with prices recorded there in the last 30 days.') }}</p>
                <p class="t-caption t-muted">
                    {{ __('Journey time is an estimate: the driving time on clear roads multiplied by a typical-traffic multiplier for your departure time (rush hour × 2, other daytime × 1.5, Friday × 1.2, night × 1.1). Real traffic, weather and your vehicle change it.') }}
                </p>
            </section>
        @elseif ($markets)
            <section class="stack" aria-labelledby="all-title">
                <h2 class="t-title-2" id="all-title">{{ __('All markets') }}</h2>
                <p class="t-callout t-muted">{{ __('Set your location above to see how far each market is.') }} {{ __('Under each market: the products with prices recorded there in the last 30 days.') }}</p>
                @if ($markets->isEmpty() && $group)
                    @include('markets._no-trading-markets')
                @elseif ($markets->isEmpty())
                    <x-ui.empty-state icon="store" :title="__('No markets yet')" />
                @else
                    <div class="list-group">
                        @foreach ($markets as $market)
                            <x-ui.list-row icon="store" :title="$market->displayName()" :subtitle="$subtitle($market)" :href="route('markets.show', $market)">
                                @unless ($market->hasLocation())
                                    <span class="t-caption">{{ __('Location not added yet') }}</span>
                                @endunless
                            </x-ui.list-row>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif

        @if ($nearby && $unlocated->isNotEmpty())
            <section class="stack stack-sm mt-6" aria-labelledby="unlocated-title">
                <h2 class="t-title-3" id="unlocated-title">{{ __('Location not added yet') }}</h2>
                <div class="list-group">
                    @foreach ($unlocated as $market)
                        <x-ui.list-row icon="store" :title="$market->displayName()" :subtitle="$subtitle($market)" :href="route('markets.show', $market)" />
                    @endforeach
                </div>
            </section>
        @endif

        @include('markets._attribution')
    </div>

    <x-slot:scripts><script src="{{ asset('js/markets.js').'?v='.@filemtime(public_path('js/markets.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
