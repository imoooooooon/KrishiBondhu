{{--
    My negotiations (route negotiations.index, signed in). F3. Controller: NegotiationController@index.
    Every bulk price negotiation where I am the buyer or the seller, crops and farm supplies together.
    Tabs (?filter=): all, your-turn (waiting for my answer), completed. Plain links: no JavaScript needed.
    Cards use the terms copied into each negotiation; nothing private about the item is loaded or shown.
--}}
@use('App\Models\CropListing')
@use('App\Models\PriceOffer')
@php
    $tabs = [
        'all' => [__('All'), 'list'],
        'your-turn' => [$yourTurnCount > 0 ? __('Your turn (:count)', ['count' => CropListing::localiseDigits((string) $yourTurnCount)]) : __('Your turn'), 'bell'],
        'completed' => [__('Completed'), 'circle-check'],
    ];
    $viewer = auth()->user();
@endphp
<x-layouts.app :title="__('My negotiations')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/negotiations.css').'?v='.@filemtime(public_path('css/negotiations.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('My negotiations')"
            :subtitle="__('Bulk price offers you sent as a buyer and offers buyers sent on your crops or farm supplies. Only you and the other side can see each one.')">
            <x-slot:breadcrumbs><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></x-slot:breadcrumbs>
        </x-ui.page-header>

        @if (session('status'))
            <x-ui.alert tone="success" role="status" class="mb-6">{{ session('status') }}</x-ui.alert>
        @endif

        <nav class="cluster negotiation-tabs" aria-label="{{ __('Negotiation lists') }}">
            @foreach ($tabs as $key => [$label, $icon])
                <x-ui.chip :href="route('negotiations.index', ['filter' => $key])" :selected="$filter === $key" :icon="$icon">{{ $label }}</x-ui.chip>
            @endforeach
        </nav>

        @if ($offers->isEmpty())
            @switch($filter)
                @case('your-turn')
                    <x-ui.empty-state icon="bell" :title="__('Nothing is waiting for your answer')"
                        :description="__('When the other side makes an offer or a counteroffer, it appears here.')" />
                    @break
                @case('completed')
                    <x-ui.empty-state icon="circle-check" :title="__('No finished negotiations yet')"
                        :description="__('Agreed, declined, withdrawn and unavailable negotiations appear here.')" />
                    @break
                @default
                    <x-ui.empty-state icon="hand-coins" :title="__('No negotiations yet')"
                        :description="__('Open a crop or a farm supply that takes bulk offers and send your price for a large quantity.')">
                        <div class="cluster">
                            <x-ui.button size="md" icon="wheat" :href="route('marketplace.index')">{{ __('Browse crops') }}</x-ui.button>
                            <x-ui.button size="md" variant="secondary" icon="store" :href="route('shop.index')">{{ __('Browse farm supplies') }}</x-ui.button>
                        </div>
                    </x-ui.empty-state>
            @endswitch
        @else
            <p class="t-callout t-muted mb-4" role="status">
                {{ trans_choice(':count negotiation|:count negotiations', $offers->total(), ['count' => CropListing::localiseDigits((string) $offers->total())]) }}
            </p>
            <div class="list-group">
                @foreach ($offers as $offer)
                    @php
                        $unit = $offer->unitLabel();
                        $price = PriceOffer::takaForDisplay((string) ($offer->agreed_unit_price ?? $offer->current_unit_price));
                        $role = $offer->isBuyer($viewer) ? __('You are buying') : __('You are selling');
                    @endphp
                    <x-ui.list-row :icon="$offer->itemKind() === \App\Models\PriceOffer::KIND_CROP ? 'wheat' : 'store'" :href="route('negotiations.show', $offer)"
                        :title="$offer->item_name.' · '.$offer->quantityForDisplay().' '.$unit"
                        :subtitle="$role.' · '.__('৳:price per :unit', ['price' => $price, 'unit' => $unit]).' · '.__('Updated :date', ['date' => \App\Models\PriceOffer::timestampForDisplay($offer->updated_at)])">
                        @include('negotiations._status')
                    </x-ui.list-row>
                @endforeach
            </div>
            {{ $offers->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
