{{--
    "Record a special product" (route contributor.special-products.create, market price contributor role). Issue #71.
    Controller: Contributor\SpecialProductController@create. Sending the same form twice records one special product.
--}}
<x-layouts.app :title="__('Record a special product')" narrow>
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/special-products.css').'?v='.@filemtime(public_path('css/special-products.css')) }}">
    </x-slot:head>

    <x-ui.page-header :title="__('Record a special product')" :subtitle="__('Saw something unusual at a market today, like a giant fish or a rare meat? Record it and it becomes breaking news on the home page.')">
        <x-slot:breadcrumbs>
            <a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
            <x-ui.icon name="chevron-right" size="14" />
            <a href="{{ route('contributor.special-products.index') }}">{{ __('My special products') }}</a>
        </x-slot:breadcrumbs>
    </x-ui.page-header>

    <form method="POST" action="{{ route('contributor.special-products.store') }}" enctype="multipart/form-data" class="stack stack-lg">
        @csrf
        <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">

        @include('contributor.special-products._form', ['special' => null])

        <x-ui.alert tone="info" :title="__('It will be public.')">
            {{ __('Anyone can see the headline, product, price, market, day, story and photo. Your name and phone number are not shown. Only record what you really saw.') }}
        </x-ui.alert>

        <div class="cluster">
            <x-ui.button type="submit" icon="check">{{ __('Record special product') }}</x-ui.button>
            <x-ui.button variant="tertiary" :href="route('contributor.special-products.index')">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
