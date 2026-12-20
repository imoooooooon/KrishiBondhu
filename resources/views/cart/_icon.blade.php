{{--
    The header's cart icon with the number of items, for a signed-in account ($cartCount: AppServiceProvider).
    Pointing at it, or one tap on a phone, shows a small window with the items and their photos (js/cart-preview.js
    loads cart/_preview); a mouse click goes to the cart.
    Without JavaScript it is a normal link to the cart.
--}}
<div class="cart-menu" data-cart-menu>
    <x-ui.icon-button icon="shopping-cart" :label="__('Cart')" :href="route('cart.show')" data-cart-open
        :badge="$cartCount ? \App\Models\CropListing::localiseDigits($cartCount > 99 ? '99+' : (string) $cartCount) : null" />
    <div class="cart-menu__panel" data-cart-panel role="dialog" aria-label="{{ __('Cart') }}" tabindex="-1" hidden></div>
</div>
