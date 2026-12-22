{{--
    Main page layout. Every page uses it:
    <x-layouts.app title="My listings" description="...">
        <div class="container"> ... </div>
    </x-layouts.app>
    Set :narrow="true" for forms and reading pages (720 px column). Page-specific scripts go in the "scripts" slot.

    Three presentations of the same page (docs/design-system.md §5.1), chosen here only, never by controllers:
    - public: header + footer, for visitors and the landing page;
    - app shell: sidebar + top bar, for signed-in people on every other page;
    - embedded: the page alone, when it is loaded inside a popup (iframe, or a request with X-KB-Embed: 1).
--}}
@props(['title' => null, 'description' => null, 'narrow' => false, 'voiceBoard' => []])
@php
    $assetVersion = fn (string $path) => asset($path).'?v='.(@filemtime(public_path($path)) ?: '1');
    $embedded = request()->header('Sec-Fetch-Dest') === 'iframe' || request()->header('X-KB-Embed') === '1';
    $shell = ! $embedded && auth()->check() && ! request()->routeIs('home');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light" @class(['has-shell' => $shell, 'is-embedded' => $embedded]) @if (auth()->user()?->low_data_mode) data-low-data @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name', 'Krishi Bondhu') }}</title>
    @if ($description)<meta name="description" content="{{ $description }}">@endif
    <meta name="theme-color" content="#134A23">
    <script>
        (function () {
            var theme;
            try { theme = localStorage.getItem('kb-theme'); } catch (e) {}
            if (theme !== 'light' && theme !== 'dark') {
                theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            document.documentElement.setAttribute('data-theme', theme);
            document.documentElement.classList.add('js');
        })();
    </script>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preload" href="{{ asset('fonts/inter-tight/inter-tight-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ $assetVersion('css/tokens.css') }}">
    <link rel="stylesheet" href="{{ $assetVersion('css/app.css') }}">
    @if (auth()->check() && ! $embedded)
        <link rel="stylesheet" href="{{ $assetVersion('css/market-voice.css') }}">
    @endif
    {{ $head ?? '' }}
</head>
<body>
    @if ($embedded)
        <main id="main" class="main embed-main" tabindex="-1">@include('partials.main-content')</main>
    @elseif ($shell)
        <a class="skip-link" href="#main">{{ __('Skip to content') }}</a>
        <div class="app-shell" data-app-shell>
            @include('partials.app-sidebar')
            <div class="app-shell__scrim" data-sidebar-close hidden></div>
            <div class="app-shell__content">
                @include('partials.app-topbar')
                <main id="main" class="main app-main" tabindex="-1">@include('partials.main-content')</main>
                @include('partials.app-footer')
            </div>
        </div>
        @include('partials.popup')
    @else
        <a class="skip-link" href="#main">{{ __('Skip to content') }}</a>
        @include('partials.site-header')
        <main id="main" class="main" tabindex="-1">@include('partials.main-content')</main>
        @include('partials.site-footer')
    @endif

    <script src="{{ $assetVersion('js/app.js') }}" defer></script>
    {{-- The voice assistant and the cart window belong to the page, not to a form shown inside a popup. --}}
    @if (auth()->check() && ! $embedded)
        <x-ui.bangla-voice-controls :board="$voiceBoard" />
        <script type="module" src="{{ $assetVersion('js/market-voice.js') }}"></script>
        <script src="{{ $assetVersion('js/voice-move.js') }}" defer></script>
        <script src="{{ $assetVersion('js/cart-preview.js') }}" defer></script>
    @endif
    <script src="{{ $assetVersion('js/select-search.js') }}" defer></script>
    {{ $scripts ?? '' }}
</body>
</html>
