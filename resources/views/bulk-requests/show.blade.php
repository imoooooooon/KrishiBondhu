{{--
    One bulk request (route bulk-requests.show, signed in). F2. Controller: BulkRequestController@show.
    Buyer ($isOwner): every offer to compare, "Select this offer" (?confirm_bid=ID shows the confirmation box),
    "Close request" (?confirm=close), and after a selection the permanent agreed terms.
    Farmer: the request, then their own offer and its outcome, or the offer form, or why they cannot offer.
    A farmer never receives another farmer's offer, price or the selected price in this HTML.
--}}
@use('App\Models\Bid')
@use('App\Models\BulkRequest')
@use('App\Models\CropListing')
@php
    $unit = $bulkRequest->unitLabel();
    $award = $bulkRequest->award;
    $status = $bulkRequest->effectiveStatus();
    $listTab = $isOwner ? 'mine' : ($myBid ? 'my-bids' : 'open');
@endphp
<x-layouts.app :title="$bulkRequest->crop_name.' · '.$bulkRequest->reference()">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/crop-listings.css').'?v='.@filemtime(public_path('css/crop-listings.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/bulk-requests.css').'?v='.@filemtime(public_path('css/bulk-requests.css')) }}">
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="$bulkRequest->crop_name.' · '.$bulkRequest->quantityForDisplay().' '.$unit"
            :eyebrow="$bulkRequest->reference()">
            <x-slot:breadcrumbs><a href="{{ route('bulk-requests.index', ['view' => $listTab]) }}">{{ __('Bulk requests') }}</a></x-slot:breadcrumbs>
            <x-slot:actions>@include('bulk-requests._status')</x-slot:actions>
        </x-ui.page-header>

        <div class="bulk-layout">
            <div class="stack stack-lg">
                @if ($isOwner)
                    {{-- ===== Buyer ===== --}}
                    @if ($award)
                        <section class="card bulk-receipt" aria-labelledby="receipt-title">
                            <h2 class="t-title-2" id="receipt-title">{{ __('You selected :offer', ['offer' => $award->bid ? $award->bid->reference() : '']) }}</h2>
                            <p class="bulk-total t-title-3">
                                <span class="t-num">{{ $award->quantityForDisplay() }} {{ $award->unitLabel() }} ×</span>
                                <x-ui.price :amount="$award->agreed_unit_price" :unit="$award->unitLabel()" />
                                <span>=</span>
                                <x-ui.price :amount="$award->subtotal()" :decimals="2" />
                            </p>
                            <dl class="listing-facts">
                                <div><dt>{{ __('Crop') }}</dt><dd class="listing-text">{{ $award->crop_name }}</dd></div>
                                <div><dt>{{ __('Delivery') }}</dt><dd>{{ $award->deliveryLabel() }}</dd></div>
                                <div><dt>{{ __('Delivery area') }}</dt><dd class="listing-text">{{ $award->delivery_area }}</dd></div>
                                <div><dt>{{ __('Available from') }}</dt><dd>{{ CropListing::localiseDigits($award->available_on->translatedFormat('j M Y')) }}</dd></div>
                                <div><dt>{{ __('Selected on') }}</dt><dd>{{ CropListing::localiseDigits($award->selected_at->timezone(CropListing::TIMEZONE)->translatedFormat('j M Y, g:i a')) }}</dd></div>
                            </dl>
                            <x-ui.alert tone="info">{{ __('These agreed terms are saved and do not change if the farmer edits the listing. Turn them into an order to set the stock aside; the order keeps this price.') }}</x-ui.alert>
                            {{-- F5: one order per selected offer, at the agreed terms. --}}
                            <div>
                                @if ($awardOrder)
                                    <x-ui.button icon="receipt" :href="route('orders.show', $awardOrder)">{{ __('View order') }} · {{ $awardOrder->reference() }}</x-ui.button>
                                @else
                                    <x-ui.button icon="shopping-cart" :href="route('checkout.show', ['award' => $bulkRequest->id])">{{ __('Review order') }}</x-ui.button>
                                @endif
                            </div>
                        </section>
                    @elseif ($status === BulkRequest::STATUS_CLOSED)
                        <x-ui.alert tone="neutral" :title="__('You closed this request without selecting an offer.')">
                            {{ __('Farmers can no longer send offers. Post a new request if you still need this crop.') }}
                        </x-ui.alert>
                    @elseif ($status === BulkRequest::STATUS_EXPIRED)
                        <x-ui.alert tone="warning" :title="__('This request expired.')">
                            {{ __('Its needed-by date has passed, so no more offers can be sent or selected. Post a new request if you still need this crop.') }}
                        </x-ui.alert>
                    @endif

                    @if ($confirmClose)
                        <section class="card bulk-confirm bulk-confirm--danger" id="confirm" tabindex="-1" aria-labelledby="close-title">
                            <h2 class="t-title-2" id="close-title">{{ __('Close this request without selecting an offer?') }}</h2>
                            <p>{{ __('Farmers will no longer be able to send offers, and you cannot select one of the offers below afterwards. This cannot be undone.') }}</p>
                            <form method="POST" action="{{ route('bulk-requests.close', $bulkRequest) }}" class="cluster">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="version" value="{{ $bulkRequest->version }}">
                                <input type="hidden" name="confirm" value="1">
                                <x-ui.button type="submit" variant="danger" icon="x">{{ __('Yes, close the request') }}</x-ui.button>
                                <x-ui.button variant="tertiary" :href="route('bulk-requests.show', $bulkRequest)">{{ __('Keep it open') }}</x-ui.button>
                            </form>
                        </section>
                    @endif

                    @if ($confirmBid)
                        @php $confirmAvailable = $confirmBid->lotIsStillAvailable($bulkRequest); @endphp
                        <section class="card bulk-confirm" id="confirm" tabindex="-1" aria-labelledby="confirm-title">
                            <h2 class="t-title-2" id="confirm-title">{{ __('Select :offer?', ['offer' => $confirmBid->reference()]) }}</h2>
                            <p class="bulk-total t-title-3">
                                <span class="t-num">{{ $bulkRequest->quantityForDisplay() }} {{ $unit }} ×</span>
                                <x-ui.price :amount="$confirmBid->unit_price" :unit="$unit" />
                                <span>=</span>
                                <x-ui.price :amount="$bulkRequest->subtotalAt((string) $confirmBid->unit_price)" :decimals="2" />
                            </p>
                            <dl class="listing-facts">
                                <div><dt>{{ __('You asked for') }}</dt><dd class="listing-text">{{ $bulkRequest->crop_name }}</dd></div>
                                <div><dt>{{ __('Offered lot') }}</dt><dd class="listing-text">{{ $confirmBid->offered_crop_name }}</dd></div>
                                <div><dt>{{ __('Delivery') }}</dt><dd>{{ $bulkRequest->deliveryLabel() }} · <span class="listing-text">{{ $bulkRequest->public_area }}</span></dd></div>
                                <div><dt>{{ __('Available from') }}</dt><dd>{{ $confirmBid->availableOnForDisplay() }}</dd></div>
                            </dl>
                            @if ($confirmAvailable)
                                <p class="t-callout">{{ __('Selecting closes the request to other offers. Each farmer sees only whether their own offer was selected. No payment is made and no stock is reserved.') }}</p>
                                <form method="POST" action="{{ route('bulk-requests.bids.accept', [$bulkRequest, $confirmBid]) }}" class="cluster">
                                    @csrf
                                    <input type="hidden" name="version" value="{{ $bulkRequest->version }}">
                                    <input type="hidden" name="confirm" value="1">
                                    <x-ui.button type="submit" icon="circle-check">{{ __('Yes, select this offer') }}</x-ui.button>
                                    <x-ui.button variant="tertiary" :href="route('bulk-requests.show', $bulkRequest).'#offers'">{{ __('Back to the offers') }}</x-ui.button>
                                </form>
                            @else
                                <x-ui.alert tone="warning" :title="__('This offer can no longer be selected.')">
                                    {{ __('The farmer changed, hid or removed this lot after sending the offer. Compare the other offers.') }}
                                </x-ui.alert>
                                <div><x-ui.button variant="secondary" :href="route('bulk-requests.show', $bulkRequest).'#offers'">{{ __('Back to the offers') }}</x-ui.button></div>
                            @endif
                        </section>
                    @endif

                    <section class="bulk-section" id="offers" aria-labelledby="offers-title">
                        <h2 class="t-title-2" id="offers-title">
                            {{ trans_choice(':count offer|:count offers', $offerCount, ['count' => CropListing::localiseDigits((string) $offerCount)]) }}
                        </h2>
                        @if ($offers->isEmpty())
                            <x-ui.empty-state icon="hand-coins" :title="__('No offers yet')"
                                :description="$bulkRequest->isAcceptingOffers()
                                    ? __('Farmers who have a matching lot can send an offer until :date. Check this page again later.', ['date' => $bulkRequest->neededByForDisplay()])
                                    : __('No farmer sent an offer before this request ended.')" />
                        @else
                            <p class="t-callout t-muted">{{ __('Cheapest first. Every offer is for the whole :quantity :unit with the delivery you asked for, so you can compare the prices directly. You choose: the cheapest offer is never selected automatically.', ['quantity' => $bulkRequest->quantityForDisplay(), 'unit' => $unit]) }}</p>
                            <ul class="bulk-offers">
                                @foreach ($offers as $bid)
                                    <li>@include('bulk-requests._offer')</li>
                                @endforeach
                            </ul>
                            {{ $offers->fragment('offers')->links('partials.pagination') }}
                        @endif
                    </section>
                @else
                    {{-- ===== Farmer ===== --}}
                    @if ($myBid)
                        @php $outcome = $myBid->outcome(); @endphp
                        <section class="card bulk-section" aria-labelledby="my-offer-title">
                            <div class="cluster cluster--between">
                                <h2 class="t-title-2" id="my-offer-title">{{ __('Your offer: :offer', ['offer' => $myBid->reference()]) }}</h2>
                                @include('bulk-requests._outcome', ['bid' => $myBid])
                            </div>
                            <p class="t-callout">
                                @switch($outcome)
                                    @case(Bid::OUTCOME_SELECTED)
                                        {{ __('The buyer selected your offer. The agreed terms are saved. When the buyer orders them, the quantity is taken from your lot and the order appears in your received orders.') }}
                                        @if ($awardOrder)
                                            <a href="{{ route('farmer.orders.show', $awardOrder) }}">{{ __('View order') }} · {{ $awardOrder->reference() }}</a>
                                        @endif
                                        @break
                                    @case(Bid::OUTCOME_NOT_SELECTED)
                                        {{ __('The buyer selected another offer. Other farmers’ offers are not shown.') }}
                                        @break
                                    @case(Bid::OUTCOME_CLOSED)
                                        {{ __('The buyer closed this request without selecting an offer.') }}
                                        @break
                                    @case(Bid::OUTCOME_EXPIRED)
                                        {{ __('The request expired before the buyer selected an offer.') }}
                                        @break
                                    @default
                                        {{ __('The buyer has not decided yet. Offers are final, so this offer cannot be changed.') }}
                                @endswitch
                            </p>
                            <p class="bulk-total t-title-3">
                                <span class="t-num">{{ $bulkRequest->quantityForDisplay() }} {{ $unit }} ×</span>
                                <x-ui.price :amount="$myBid->unit_price" :unit="$unit" />
                                <span>=</span>
                                <x-ui.price :amount="$bulkRequest->subtotalAt((string) $myBid->unit_price)" :decimals="2" />
                            </p>
                            <dl class="listing-facts">
                                <div>
                                    <dt>{{ __('Your lot') }}</dt>
                                    <dd>
                                        @if ($myBid->listing && ! $myBid->listing->trashed())
                                            <a href="{{ route('farmer.listings.show', $myBid->listing) }}" class="listing-text">{{ $myBid->offered_crop_name }}</a>
                                        @else
                                            <span class="listing-text">{{ $myBid->offered_crop_name }}</span>
                                            <span class="t-caption t-muted listing-facts__note">{{ __('Listing removed') }}</span>
                                        @endif
                                    </dd>
                                </div>
                                <div><dt>{{ __('Available from') }}</dt><dd>{{ $myBid->availableOnForDisplay() }}</dd></div>
                                @if ($myBid->note)
                                    <div><dt>{{ __('Your note') }}</dt><dd class="listing-text listing-text--lines">{{ $myBid->note }}</dd></div>
                                @endif
                            </dl>
                            @if ($outcome === Bid::OUTCOME_PENDING)
                                <p class="t-caption t-muted">{{ __('If you edit, hide or remove this lot before the buyer decides, the buyer can no longer select this offer.') }}</p>
                            @endif
                        </section>
                    @elseif ($canBid && $eligibleLots->isEmpty())
                        <x-ui.alert tone="warning" :title="__('You have no lot that can fill this request')">
                            <p>{{ __('To send an offer you need one published crop listing that:') }}</p>
                            <ul class="bulk-requirements">
                                <li>{{ __('is sold in :unit and has at least :quantity :unit', ['unit' => $unit, 'quantity' => $bulkRequest->quantityForDisplay()]) }}</li>
                                <li>{{ __('accepts this delivery arrangement: :delivery', ['delivery' => $bulkRequest->deliveryLabel()]) }}</li>
                                @if ($bulkRequest->wanted_grade)
                                    <li>{{ __('is marked with this sorting: :grade', ['grade' => $bulkRequest->wantedGradeLabel()]) }}</li>
                                @endif
                            </ul>
                        </x-ui.alert>
                        <div class="cluster">
                            <x-ui.button size="md" icon="plus" :href="route('farmer.listings.create')">{{ __('Add crop listing') }}</x-ui.button>
                            @if ($hasPublishedLots)
                                <x-ui.button size="md" variant="secondary" icon="list" :href="route('farmer.listings.index')">{{ __('My crop listings') }}</x-ui.button>
                            @endif
                        </div>
                    @elseif ($canBid)
                        @include('bulk-requests._bid-form')
                    @endif
                @endif
            </div>

            <aside class="stack">
                <x-ui.card class="stack">
                    <h2 class="t-title-3">{{ __('Request details') }}</h2>
                    @include('bulk-requests._summary')
                </x-ui.card>
                @if ($isOwner && $bulkRequest->isAcceptingOffers() && ! $confirmClose)
                    <div>
                        <x-ui.button variant="secondary" size="md" icon="x" :href="route('bulk-requests.show', [$bulkRequest, 'confirm' => 'close']).'#confirm'">{{ __('Close without selecting') }}</x-ui.button>
                    </div>
                @endif
            </aside>
        </div>
    </div>
</x-layouts.app>
