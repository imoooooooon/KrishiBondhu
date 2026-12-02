{{--
    Bulk requests (route bulk-requests.index, signed in). F2. Controller: BulkRequestController@index.
    Tabs (?view=): mine = requests I posted (everyone); open = other people's requests still taking offers
    (farmers); my-bids = offers I sent, with their outcome (farmers). Plain links: no JavaScript needed.
    $items: paginated BulkRequest (mine, open) or Bid (my-bids).
--}}
@use('App\Models\BulkRequest')
@use('App\Models\CropListing')
@php
    $tabs = ['mine' => [__('My requests'), 'package']];
    if ($isFarmer) {
        $tabs['open'] = [__('Open requests'), 'list'];
        $tabs['my-bids'] = [__('My offers'), 'hand-coins'];
    }
    $subtitle = match ($view) {
        'open' => __('Buyers who need a large amount of a crop. Offer one of your published lots for the whole quantity.'),
        'my-bids' => __('The offers you sent and what the buyer decided. Other farmers’ offers are never shown to you.'),
        default => __('Requests you posted as a buyer. Compare the offers farmers send and select one.'),
    };
@endphp
<x-layouts.app :title="__('Bulk requests')">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/crop-listings.css').'?v='.@filemtime(public_path('css/crop-listings.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/bulk-requests.css').'?v='.@filemtime(public_path('css/bulk-requests.css')) }}">
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Bulk requests')" :subtitle="$subtitle">
            <x-slot:breadcrumbs><a href="{{ route('marketplace.index') }}">{{ __('Marketplace') }}</a></x-slot:breadcrumbs>
            <x-slot:actions>
                <x-ui.button size="md" icon="plus" :href="route('bulk-requests.create')">{{ __('Post a bulk request') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        @if (count($tabs) > 1)
            <nav class="cluster bulk-tabs" aria-label="{{ __('Bulk request lists') }}">
                @foreach ($tabs as $key => [$label, $icon])
                    <x-ui.chip :href="route('bulk-requests.index', ['view' => $key])" :selected="$view === $key" :icon="$icon">{{ $label }}</x-ui.chip>
                @endforeach
            </nav>
        @endif

        @if ($items->isEmpty())
            @switch($view)
                @case('open')
                    <x-ui.empty-state icon="list" :title="__('No open requests right now')"
                        :description="__('When a buyer posts a bulk request, it appears here until its needed-by date.')">
                        <x-ui.button size="md" variant="secondary" icon="list" :href="route('farmer.listings.index')">{{ __('My crop listings') }}</x-ui.button>
                    </x-ui.empty-state>
                    @break
                @case('my-bids')
                    <x-ui.empty-state icon="hand-coins" :title="__('You have not sent any offers yet')"
                        :description="__('Open a request on the Open requests tab and offer one of your published lots.')">
                        <x-ui.button size="md" variant="secondary" :href="route('bulk-requests.index', ['view' => 'open'])">{{ __('See open requests') }}</x-ui.button>
                    </x-ui.empty-state>
                    @break
                @default
                    <x-ui.empty-state icon="package" :title="__('You have not posted a bulk request yet')"
                        :description="__('Tell farmers what you need: the crop, how much, where and by when. They send you offers to compare.')">
                        <x-ui.button size="md" icon="plus" :href="route('bulk-requests.create')">{{ __('Post a bulk request') }}</x-ui.button>
                    </x-ui.empty-state>
            @endswitch
        @else
            @php
                $count = ['count' => CropListing::localiseDigits((string) $items->total())];
                $countLine = match ($view) {
                    'open' => trans_choice(':count request takes offers|:count requests take offers', $items->total(), $count),
                    'my-bids' => trans_choice(':count offer sent|:count offers sent', $items->total(), $count),
                    default => trans_choice(':count request posted|:count requests posted', $items->total(), $count),
                };
            @endphp
            <p class="t-callout t-muted mb-4" role="status">{{ $countLine }}</p>

            <div class="list-group">
                @foreach ($items as $item)
                    @if ($view === 'my-bids')
                        @php $request = $item->bulkRequest; @endphp
                        <x-ui.list-row icon="hand-coins" :href="route('bulk-requests.show', $request)"
                            :title="$request->crop_name.' · '.$request->quantityForDisplay().' '.$request->unitLabel()"
                            :subtitle="$item->reference().' · '.$request->reference().' · '.__('Your price: ৳:price per :unit', ['price' => CropListing::localiseDigits(CropListing::trimDecimal((string) $item->unit_price)), 'unit' => $request->unitLabel()])">
                            @include('bulk-requests._outcome', ['bid' => $item])
                        </x-ui.list-row>
                    @elseif ($view === 'open')
                        <x-ui.list-row icon="package" :href="route('bulk-requests.show', $item)"
                            :title="$item->crop_name.' · '.$item->quantityForDisplay().' '.$item->unitLabel()"
                            :subtitle="$item->public_area.' · '.__('Needed by :date', ['date' => $item->neededByForDisplay()]).' · '.$item->wantedGradeLabel()">
                            @if ($item->offered_by_me)
                                <x-ui.badge tone="success" icon="check">{{ __('You sent an offer') }}</x-ui.badge>
                            @else
                                <span class="t-callout bulk-link-text">{{ __('View and offer') }}</span>
                            @endif
                        </x-ui.list-row>
                    @else
                        <x-ui.list-row icon="package" :href="route('bulk-requests.show', $item)"
                            :title="$item->crop_name.' · '.$item->quantityForDisplay().' '.$item->unitLabel()"
                            :subtitle="$item->reference().' · '.__('Needed by :date', ['date' => $item->neededByForDisplay()]).' · '.trans_choice(':count offer|:count offers', $item->bids_count, ['count' => CropListing::localiseDigits((string) $item->bids_count)])">
                            @include('bulk-requests._status', ['bulkRequest' => $item])
                        </x-ui.list-row>
                    @endif
                @endforeach
            </div>

            {{ $items->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
