{{--
    F1: the details of one crop listing as label/value rows. Used by the owner page, the public page and the
    "changed elsewhere" page, so buyers and farmers always read the same wording.
    $listing: CropListing with photos and deliveryOptions loaded.
    All farmer-written text is printed with {{ }}, which escapes HTML (no <script> can run from a listing).
    F3: $showPrivate (owner pages only) adds the farmer's PRIVATE lowest bulk price. The public page never passes it.
--}}
@php $showPrivate = $showPrivate ?? false; @endphp
<dl class="listing-facts">
    <div>
        <dt>{{ __('Price per :unit', ['unit' => $listing->unitLabel()]) }}</dt>
        <dd><x-ui.price :amount="$listing->price_per_unit" :unit="$listing->unitLabel()" /></dd>
    </div>
    <div>
        <dt>{{ __('Quantity offered') }}</dt>
        <dd class="t-num">{{ $listing->quantityForDisplay() }} {{ $listing->unitLabel() }}</dd>
    </div>
    <div>
        <dt>{{ __('Bulk offers') }}</dt>
        <dd>
            @if ($listing->acceptsBulkOffers())
                {{ __('Accepted from :quantity :unit', ['quantity' => $listing->bulkMinQuantityForDisplay(), 'unit' => $listing->unitLabel()]) }}
                @if ($showPrivate)
                    <span class="listing-private">
                        <x-ui.icon name="shield-check" size="16" />
                        <span>{{ __('Your lowest bulk price:') }} <x-ui.price :amount="$listing->bulk_min_unit_price" :unit="$listing->unitLabel()" /></span>
                    </span>
                    <span class="t-caption t-muted listing-facts__note">{{ __('Only you can see this minimum price.') }}</span>
                @endif
            @else
                {{ __('Not accepted. Every buyer pays the price per unit.') }}
            @endif
        </dd>
    </div>
    <div>
        <dt>{{ __('Harvest date') }}</dt>
        <dd>{{ $listing->harvest_date->translatedFormat('j F Y') }}</dd>
    </div>
    <div>
        <dt>{{ __('Area') }}</dt>
        <dd class="listing-text">{{ $listing->public_area }}</dd>
    </div>
    <div>
        <dt>{{ __('Sorting') }}</dt>
        <dd>{{ $listing->qualityGradeLabel() }}</dd>
    </div>
    <div>
        <dt>{{ __('Quality') }}</dt>
        <dd>
            <span class="listing-text listing-text--lines">{{ $listing->quality_description }}</span>
            <span class="t-caption t-muted listing-facts__note">{{ __('Described by the farmer') }}</span>
        </dd>
    </div>
    <div>
        <dt>{{ __('Delivery') }}</dt>
        <dd>
            <ul class="listing-delivery">
                @foreach ($listing->deliveryOptions as $option)
                    <li><x-ui.icon name="truck" size="16" /> {{ $option->label() }}</li>
                @endforeach
            </ul>
            @if ($listing->delivery_notes)
                <p class="t-callout listing-text listing-text--lines mt-2">{{ $listing->delivery_notes }}</p>
            @endif
        </dd>
    </div>
</dl>
