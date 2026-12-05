{{--
    Crop marketplace storefront and search (route marketplace.index, public). Controller: MarketplaceController@index.
    F1: published listings, newest first. F2: the search form is a plain GET form, so it works without JavaScript and
    a search can be refreshed or shared. All filters combine (AND). A price bound needs a unit (price per ONE unit).
    $filters: the filters in use (after a wrong filter: what was typed). $invalidFilters: true = no results are shown.
    $specials (optional): breaking special products from markets (issue #71), shown above the listings.
--}}
@use('App\Models\CropListing')
@php
    $canSell = auth()->user()?->can('create', CropListing::class) ?? false;

    // Each active-filter chip removes one filter and goes back to page 1. Removing the unit also removes the prices.
    $chipLabel = fn (string $key, string $value) => match ($key) {
        'q' => __('Crop: :value', ['value' => $value]),
        'area' => __('Area: :value', ['value' => $value]),
        'quality' => CropListing::qualityGradeLabels()[$value] ?? $value,
        'unit' => __('Unit: :value', ['value' => CropListing::unitShortLabel($value)]),
        'min_price' => __('From ৳:value', ['value' => CropListing::localiseDigits($value)]),
        'max_price' => __('Up to ৳:value', ['value' => CropListing::localiseDigits($value)]),
        default => $value,
    };
    $without = fn (string $key) => route('marketplace.index', \Illuminate\Support\Arr::except($filters, $key === 'unit' ? ['unit', 'min_price', 'max_price'] : [$key]));
    $total = CropListing::localiseDigits((string) $listings->total());
@endphp
<x-layouts.app :title="__('Marketplace')" :description="__('Buy crops directly from farmers in Bangladesh. Prices per unit set by the farmers, with real photos of each lot.')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/crop-listings.css').'?v='.@filemtime(public_path('css/crop-listings.css')) }}"></x-slot:head>

    <div class="container">
        <section class="card card--brand market-hero" aria-labelledby="market-title">
            <div class="market-hero__copy">
                <p class="t-overline market-hero__eyebrow">{{ __('Krishi Bondhu marketplace') }}</p>
                <h1 class="t-title-1" id="market-title">{{ __('Fresh crops, straight from farmers') }}</h1>
                <p class="t-muted">{{ __('Each farmer sets the price per unit and shows photos of the actual crop. Delivery is arranged with the farmer.') }}</p>
            </div>
            <div class="cluster">
                @if ($canSell)
                    <x-ui.button variant="accent" icon="plus" :href="route('farmer.listings.create')">{{ __('Sell your crop') }}</x-ui.button>
                    <x-ui.button variant="secondary" icon="list" :href="route('farmer.listings.index')">{{ __('Manage my listings') }}</x-ui.button>
                @endif
                @guest
                    <x-ui.button variant="accent" icon="sprout" :href="route('register')">{{ __('Join to sell your crop') }}</x-ui.button>
                @endguest
            </div>
        </section>

        <ul class="market-points" aria-label="{{ __('How the marketplace works') }}">
            <li><x-ui.icon name="hand-coins" /> <span>{{ __('Price per unit, set by the farmer') }}</span></li>
            <li><x-ui.icon name="image" /> <span>{{ __('Photos of the actual crop lot') }}</span></li>
            <li><x-ui.icon name="truck" /> <span>{{ __('Pickup or delivery agreed with the farmer') }}</span></li>
        </ul>

        {{-- Breaking special products from markets (issue #71, Jarif). Not shown after a wrong filter or when there are none. --}}
        @include('special-products._breaking-strip', ['specials' => $specials ?? collect()])

        {{-- F2: search. Every control has a visible label; errors are listed above and next to their field. --}}
        <section class="card market-filter" aria-labelledby="search-title">
            <div class="cluster cluster--between">
                <h2 class="t-title-2" id="search-title">{{ __('Find crops') }}</h2>
                <div class="cluster">
                    <x-ui.button size="md" variant="secondary" icon="list" :href="route('bulk-requests.index')">{{ __('Bulk requests') }}</x-ui.button>
                    <x-ui.button size="md" variant="tertiary" icon="plus" :href="route('bulk-requests.create')">{{ __('Post a bulk request') }}</x-ui.button>
                </div>
            </div>

            @if ($invalidFilters)
                <x-ui.alert tone="danger" role="alert" :title="__('Please fix the search filters.')">
                    <ul class="listing-error-list">
                        @foreach ($errors->getMessages() as $key => $messages)
                            @foreach ($messages as $message)
                                <li><a href="#field-{{ $key }}">{{ $message }}</a></li>
                            @endforeach
                        @endforeach
                    </ul>
                </x-ui.alert>
            @endif

            <form method="GET" action="{{ route('marketplace.index') }}" class="market-filter__form" role="search" aria-label="{{ __('Search crops') }}">
                <div class="market-filter__fields">
                    <x-ui.field name="q" type="search" :label="__('Crop name')" :value="$filters['q'] ?? null" maxlength="100"
                        :placeholder="__('Like potato or rice')" autocomplete="off" />
                    <x-ui.field name="area" type="search" :label="__('Area')" :value="$filters['area'] ?? null" maxlength="120"
                        :placeholder="__('Like Bogura or Savar')" autocomplete="off" />
                    <x-ui.select name="quality" :label="__('Sorting')" :value="$filters['quality'] ?? ''"
                        :options="['' => __('Any sorting')] + CropListing::qualityGradeLabels()" />
                </div>
                <fieldset class="fieldset">
                    <legend class="field__label">{{ __('Price per unit') }}</legend>
                    <p class="field__hint">{{ __('Choose a unit to filter by price. Prices are in taka for ONE unit.') }}</p>
                    <div class="market-filter__fields">
                        <x-ui.select name="unit" :label="__('Unit')" :value="$filters['unit'] ?? ''"
                            :options="['' => __('Any unit')] + CropListing::unitLabels()" />
                        <x-ui.field name="min_price" :label="__('Lowest price')" :value="$filters['min_price'] ?? null" prefix="৳" inputmode="decimal" autocomplete="off" />
                        <x-ui.field name="max_price" :label="__('Highest price')" :value="$filters['max_price'] ?? null" prefix="৳" inputmode="decimal" autocomplete="off" />
                    </div>
                </fieldset>
                <div class="cluster">
                    <x-ui.button type="submit" size="md" icon="search">{{ __('Apply filters') }}</x-ui.button>
                    @if ($filters !== [])
                        <x-ui.button variant="tertiary" size="md" :href="route('marketplace.index')">{{ __('Clear filters') }}</x-ui.button>
                    @endif
                </div>
            </form>

            @if (! $invalidFilters && $filters !== [])
                <div class="cluster market-filter__active">
                    <span class="t-callout t-muted">{{ __('Active filters:') }}</span>
                    @foreach ($filters as $key => $value)
                        <x-ui.chip :href="$without($key)" icon="x" :aria-label="__('Remove filter: :filter', ['filter' => $chipLabel($key, $value)])">{{ $chipLabel($key, $value) }}</x-ui.chip>
                    @endforeach
                </div>
            @endif
        </section>

        <h2 class="t-title-2 mb-4">{{ __('Available crops') }}</h2>

        @if ($invalidFilters)
            <x-ui.empty-state icon="search" :title="__('No results until the filters are fixed')"
                :description="__('Correct the filter marked above, or clear the filters to see every crop.')">
                <x-ui.button size="md" variant="secondary" :href="route('marketplace.index')">{{ __('Clear filters') }}</x-ui.button>
            </x-ui.empty-state>
        @elseif ($listings->isEmpty() && $filters !== [])
            <x-ui.empty-state icon="search" :title="__('No crops match your search')"
                :description="__('Try a wider price range, another area or fewer filters. You can also post a bulk request and let farmers send you offers.')">
                <x-ui.button size="md" variant="secondary" :href="route('marketplace.index')">{{ __('Clear filters') }}</x-ui.button>
                <x-ui.button size="md" icon="plus" :href="route('bulk-requests.create')">{{ __('Post a bulk request') }}</x-ui.button>
            </x-ui.empty-state>
        @elseif ($listings->isEmpty())
            <x-ui.empty-state icon="wheat" :title="__('No crops are listed yet')" :description="__('Farmers have not published any crops yet. Please check again soon.')">
                @if ($canSell)
                    <x-ui.button size="md" icon="plus" :href="route('farmer.listings.create')">{{ __('Add crop listing') }}</x-ui.button>
                @endif
            </x-ui.empty-state>
        @else
            <p class="t-callout t-muted mb-4" role="status">
                {{ $filters === []
                    ? trans_choice(':count crop available|:count crops available', $listings->total(), ['count' => $total])
                    : trans_choice(':count crop matches your search|:count crops match your search', $listings->total(), ['count' => $total]) }}
            </p>

            <ul class="grid market-grid">
                @foreach ($listings as $listing)
                    <li>@include('marketplace._card')</li>
                @endforeach
            </ul>

            {{ $listings->links('partials.pagination') }}
        @endif
    </div>

    <x-slot:scripts><script src="{{ asset('js/crop-listings.js').'?v='.@filemtime(public_path('js/crop-listings.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
