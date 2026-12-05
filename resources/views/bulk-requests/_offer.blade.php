{{--
    F2: one offer on the buyer's comparison list (only the request's buyer ever sees this).
    $bid: Bid with listing (withTrashed) + deliveryOptions + coverPhoto loaded. $bulkRequest: the request.
    The farmer is identified by the offer reference, never by name, phone or email. The lot links to its public page
    only while that page is public; otherwise "Listing unavailable".
--}}
@use('App\Models\CropListing')
@php
    $unit = $bulkRequest->unitLabel();
    $selected = $bulkRequest->award?->bid_id === $bid->id;
    $available = $bid->lotIsStillAvailable($bulkRequest);
    $public = $bid->listing && ! $bid->listing->trashed() && $bid->listing->isPublished();
@endphp
<article @class(['card', 'bulk-offer', 'bulk-offer--selected' => $selected, 'bulk-offer--unavailable' => ! $selected && ! $available])
    aria-labelledby="offer-{{ $bid->id }}-title">
    <div class="cluster cluster--between">
        <h3 class="t-title-3" id="offer-{{ $bid->id }}-title">{{ $bid->reference() }}</h3>
        <div class="cluster">
            @if ($selected)
                <x-ui.badge tone="success" icon="circle-check">{{ __('Selected') }}</x-ui.badge>
            @elseif (! $available && $bulkRequest->isAcceptingOffers())
                <x-ui.badge tone="warning" icon="triangle-alert">{{ __('Lot changed: cannot be selected') }}</x-ui.badge>
            @endif
        </div>
    </div>

    <div class="bulk-offer__price">
        <x-ui.price :amount="$bid->unit_price" :unit="$unit" />
        <p class="bulk-total t-callout">
            <span class="t-muted">{{ __('Crop total for :quantity :unit:', ['quantity' => $bulkRequest->quantityForDisplay(), 'unit' => $unit]) }}</span>
            <x-ui.price :amount="$bulkRequest->subtotalAt((string) $bid->unit_price)" :decimals="2" />
        </p>
        <p class="t-caption t-muted">{{ __('Delivery cost and fees are not included.') }}</p>
    </div>

    <dl class="listing-facts">
        <div>
            <dt>{{ __('Offered lot') }}</dt>
            <dd>
                @if ($public)
                    <a href="{{ route('marketplace.show', $bid->listing) }}" class="listing-text">{{ $bid->offered_crop_name }}</a>
                @else
                    <span class="listing-text">{{ $bid->offered_crop_name }}</span>
                    <span class="t-caption t-muted listing-facts__note">{{ __('Listing unavailable') }}</span>
                @endif
                <span class="t-caption t-muted listing-facts__note">{{ __('You asked for: :crop', ['crop' => $bulkRequest->crop_name]) }}</span>
            </dd>
        </div>
        @if ($bid->listing)
            <div>
                <dt>{{ __('Sorting') }}</dt>
                <dd>{{ $bid->listing->qualityGradeLabel() }}</dd>
            </div>
        @endif
        <div>
            <dt>{{ __('Delivery') }}</dt>
            <dd>{{ $bulkRequest->deliveryLabel() }}</dd>
        </div>
        <div>
            <dt>{{ __('Available from') }}</dt>
            <dd>{{ $bid->availableOnForDisplay() }}</dd>
        </div>
        @if ($bid->note)
            <div>
                <dt>{{ __('Farmer’s note') }}</dt>
                <dd class="listing-text listing-text--lines">{{ $bid->note }}</dd>
            </div>
        @endif
    </dl>

    @if ($bulkRequest->isAcceptingOffers())
        @if ($available)
            <div>
                <x-ui.button size="md" icon="circle-check" :href="route('bulk-requests.show', [$bulkRequest, 'confirm_bid' => $bid->id, 'offers_page' => request('offers_page')]).'#confirm'">{{ __('Select this offer') }}</x-ui.button>
            </div>
        @else
            <p class="t-callout t-muted">{{ __('The farmer changed, hid or removed this lot after sending the offer, so it cannot be selected. Compare the other offers.') }}</p>
        @endif
    @endif
</article>
