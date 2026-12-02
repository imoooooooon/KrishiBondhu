{{--
    F2: the terms of one bulk request, as label/value rows. The buyer and the farmers read the same wording.
    $bulkRequest: BulkRequest. Text the buyer typed is printed with {{ }}, which escapes HTML.
    The buyer's name and phone are never shown: farmers see "Posted by a buyer".
--}}
<dl class="listing-facts">
    <div>
        <dt>{{ __('Quantity wanted') }}</dt>
        <dd class="t-body-strong t-num">{{ $bulkRequest->quantityForDisplay() }} {{ $bulkRequest->unitLabel() }}</dd>
    </div>
    <div>
        <dt>{{ __('Sorting wanted') }}</dt>
        <dd>{{ $bulkRequest->wantedGradeLabel() }}</dd>
    </div>
    <div>
        <dt>{{ __('Delivery') }}</dt>
        <dd>
            <span class="cluster bulk-inline"><x-ui.icon name="truck" size="16" /> {{ $bulkRequest->deliveryLabel() }}</span>
        </dd>
    </div>
    <div>
        <dt>{{ __('Delivery area') }}</dt>
        <dd class="listing-text">{{ $bulkRequest->public_area }}</dd>
    </div>
    <div>
        <dt>{{ __('Needed by') }}</dt>
        <dd>
            {{ $bulkRequest->neededByForDisplay() }}
            <span class="t-caption t-muted listing-facts__note">{{ __('Offers are accepted until the end of this day (Bangladesh time).') }}</span>
        </dd>
    </div>
    <div>
        <dt>{{ __('Target price') }}</dt>
        <dd>
            @if ($bulkRequest->target_price !== null)
                <x-ui.price :amount="$bulkRequest->target_price" :unit="$bulkRequest->unitLabel()" />
                <span class="t-caption t-muted listing-facts__note">{{ __('A guide from the buyer. Offers may be higher or lower.') }}</span>
            @else
                <span class="t-muted">{{ __('No target price') }}</span>
            @endif
        </dd>
    </div>
    @if ($bulkRequest->notes)
        <div>
            <dt>{{ __('Notes') }}</dt>
            <dd class="listing-text listing-text--lines">{{ $bulkRequest->notes }}</dd>
        </div>
    @endif
    <div>
        <dt>{{ __('Posted') }}</dt>
        <dd>{{ \App\Models\CropListing::localiseDigits($bulkRequest->created_at->timezone(\App\Models\CropListing::TIMEZONE)->translatedFormat('j M Y')) }} · {{ __('by a buyer') }}</dd>
    </div>
</dl>
