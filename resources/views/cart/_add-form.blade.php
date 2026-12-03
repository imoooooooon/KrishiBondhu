{{--
    F5: "Add to cart" on a public item page (marketplace.show for crops, shop.show for farm supplies).
    $item: CropListing|AgriculturalProduct (published). $cartToken: a new form token. $isOwner: the viewer owns it.
    Adding reserves nothing: stock is taken only when the order is confirmed. Works without JavaScript.
    Field names are cart_quantity / cart_token because the same page also has the bulk offer form.
--}}
@php
    $unit = $item->unitLabel();
    $soldOut = \Brick\Math\BigDecimal::of($item->offerStock())->isZero();
@endphp
@if (session('cart_status'))
    <x-ui.alert tone="success" role="status">
        {{ session('cart_status') }} <a href="{{ route('cart.show') }}">{{ __('View cart') }}</a>
    </x-ui.alert>
@endif
@if ($isOwner)
    {{-- The owner's own page notice is shown by the page itself. --}}
@elseif ($soldOut)
    <p class="t-callout"><x-ui.badge icon="package">{{ __('Sold out') }}</x-ui.badge> {{ __('This item cannot be bought until the seller restocks.') }}</p>
@elseif (! auth()->check())
    <p class="t-callout t-muted">{{ __('Sign in to buy. Anyone with an account can buy.') }}</p>
    <div><x-ui.button size="md" icon="log-in" :href="route('login')">{{ __('Sign in') }}</x-ui.button></div>
@else
    @if ($errors->hasAny(['cart_quantity', 'cart_token']))
        <x-ui.alert tone="danger" role="alert" tabindex="-1" data-error-summary :title="__('Nothing was added to your cart.')">
            {{ $errors->first('cart_quantity') ?: $errors->first('cart_token') }}
        </x-ui.alert>
    @endif
    <form method="POST" action="{{ route('cart.items.store') }}" class="stack stack-sm" novalidate data-submit-once>
        @csrf
        <input type="hidden" name="item_type" value="{{ $item instanceof \App\Models\CropListing ? 'crop' : 'supply' }}">
        <input type="hidden" name="item_id" value="{{ $item->id }}">
        <input type="hidden" name="cart_token" value="{{ $cartToken }}">
        <x-ui.field name="cart_quantity" :label="__('How much do you need? (:unit)', ['unit' => $unit])" value="1" inputmode="decimal" autocomplete="off" id="product-quantity"
            :hint="$item->isCountedUnit() ? __('Whole :unit only.', ['unit' => $unit]) : __('Up to 3 decimal places, like 2.5.')" />
        <x-ui.button type="submit" icon="shopping-cart" block>{{ __('Add to cart') }}</x-ui.button>
    </form>
    <p class="t-caption t-muted">{{ __('Adding to the cart reserves nothing. The stock is set aside when you confirm the order.') }}</p>
@endif
