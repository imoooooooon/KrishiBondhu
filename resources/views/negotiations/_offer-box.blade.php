{{--
    F3: the bulk offer area on a public item page (inside marketplace.show for crops and shop.show for farm supplies;
    each page gives it its own heading and box). Include it only when the owner accepts bulk offers.
    $item: CropListing|AgriculturalProduct (published). $action: the item's offer route. $openOffer: the viewer's open
    negotiation on this item (or null). $offerToken: a new form token. $isOwner: the viewer owns the item.
    Only PUBLIC terms appear here: the listed price and the threshold. The owner's private lowest price is never
    printed, not even as an input limit (no min= attribute), and it is not in any error message.
    Works without JavaScript: a normal form that posts and redirects to the negotiation.
--}}
@php
    $unit = $item->unitLabel();
    $minimum = $item->bulkMinQuantityForDisplay();
    $listed = \App\Models\CropListing::localiseDigits(\App\Models\CropListing::trimDecimal($item->offerListedPrice()));
@endphp
<p class="t-callout">
    {{ __('Bulk offers from :quantity :unit. For that much or more, you can offer your own price per :unit, up to the listed price. The seller can accept, decline or reply with another price.', ['quantity' => $minimum, 'unit' => $unit]) }}
</p>

@if ($isOwner)
    <p class="t-callout t-muted">{{ __('Buyers see this. Offers on your item arrive in My negotiations.') }}</p>
    <div><x-ui.button size="md" variant="secondary" icon="hand-coins" :href="route('negotiations.index')">{{ __('My negotiations') }}</x-ui.button></div>
@elseif (! $item->bulkAvailableNow())
    <p class="t-callout t-muted">{{ __('There is not enough stock for a bulk order right now.') }}</p>
@elseif (! auth()->check())
    <p class="t-callout t-muted">{{ __('Sign in to make a bulk offer. Anyone with an account can buy.') }}</p>
    <div><x-ui.button size="md" variant="secondary" icon="log-in" :href="route('login')">{{ __('Sign in') }}</x-ui.button></div>
@elseif ($openOffer)
    <x-ui.alert tone="info" :title="__('You are already negotiating this item')">
        {{ __(':quantity :unit, latest proposal ৳:price per :unit. One negotiation per item at a time: continue it there.', [
            'quantity' => $openOffer->quantityForDisplay(), 'unit' => $unit,
            'price' => \App\Models\CropListing::localiseDigits(\App\Models\CropListing::trimDecimal((string) $openOffer->current_unit_price)),
        ]) }}
    </x-ui.alert>
    <div><x-ui.button size="md" icon="arrow-right" :href="route('negotiations.show', $openOffer)">{{ __('Open the negotiation') }}</x-ui.button></div>
@else
    @php $offerErrors = collect(['offer', 'submission_token', 'quantity', 'unit_price'])->flatMap(fn ($key) => $errors->get($key)); @endphp
    @if ($offerErrors->isNotEmpty())
        {{-- Focused by negotiations.js / crop-listings.js; each message is also next to its field. --}}
        <x-ui.alert tone="danger" role="alert" tabindex="-1" data-error-summary :title="__('Your offer was not sent.')">
            <ul class="negotiation-error-list">@foreach ($offerErrors as $message)<li>{{ $message }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif
    <form method="POST" action="{{ $action }}" class="stack stack-sm" novalidate data-submit-once>
        @csrf
        <input type="hidden" name="submission_token" value="{{ $offerToken }}">
        <x-ui.field name="quantity" :label="__('Quantity (:unit)', ['unit' => $unit])" inputmode="decimal" autocomplete="off" required
            :hint="__('At least :quantity :unit. It stays fixed during the negotiation.', ['quantity' => $minimum, 'unit' => $unit])" />
        <x-ui.field name="unit_price" :label="__('Your price per :unit', ['unit' => $unit])" prefix="৳" inputmode="decimal" autocomplete="off" required
            :hint="__('Price for ONE :unit, not the total. At most ৳:price, the listed price.', ['unit' => $unit, 'price' => $listed])" />
        <x-ui.button type="submit" variant="secondary" icon="hand-coins" block>{{ __('Send bulk offer') }}</x-ui.button>
    </form>
    <p class="t-caption t-muted">{{ __('An agreed price is for the goods only. Delivery and ordering are arranged later; no payment is taken now.') }}</p>
@endif
