{{-- App shell top bar: menu (below 1050 px), marketplace search, preferences, cart and notifications. --}}
@php $locale = app()->getLocale(); @endphp
<header class="topbar" data-topbar>
    <button type="button" class="icon-btn topbar__menu" data-sidebar-toggle aria-expanded="false" aria-controls="app-sidebar" aria-label="{{ __('Menu') }}">
        <x-ui.icon name="menu" />
    </button>
    <a href="{{ route('dashboard') }}" class="topbar__brand" aria-label="{{ __('Dashboard') }}"><x-ui.logo /></a>

    <form method="GET" action="{{ route('marketplace.index') }}" class="topbar__search" role="search">
        <label for="topbar-search" class="visually-hidden">{{ __('Search crops in the marketplace') }}</label>
        <x-ui.icon name="search" size="18" class="topbar__search-icon" />
        <input id="topbar-search" class="input topbar__search-input" type="search" name="q" maxlength="100"
               value="{{ request()->routeIs('marketplace.index') ? request('q') : '' }}"
               placeholder="{{ __('Search crops in the marketplace') }}" autocomplete="off">
    </form>

    <div class="topbar__actions">
        <form method="POST" action="{{ route('preferences.locale') }}" class="pill-switch" aria-label="{{ __('Language') }}">
            @csrf
            <button class="pill-switch__option" name="locale" value="en" lang="en" aria-pressed="{{ $locale === 'en' ? 'true' : 'false' }}">EN</button>
            <button class="pill-switch__option" name="locale" value="bn" lang="bn" aria-pressed="{{ $locale === 'bn' ? 'true' : 'false' }}">বাং</button>
        </form>
        <button type="button" class="icon-btn" data-theme-toggle aria-pressed="false" aria-label="{{ __('Dark theme') }}" title="{{ __('Dark theme') }}">
            <x-ui.icon name="moon" class="theme-icon-moon" /><x-ui.icon name="sun" class="theme-icon-sun" />
        </button>
        <x-ui.icon-button icon="shopping-cart" :label="__('Cart')" :href="route('cart.show')" />
        <x-ui.icon-button icon="bell" :label="__('Notifications')" :href="route('notifications.index')" />
    </div>
</header>
