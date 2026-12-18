{{--
    "Post a bulk request" (route bulk-requests.create, any signed-in account). F2. Controller: BulkRequestController@create.
    Three groups (spec §8): crop and quantity, delivery, optional preferences. Works without JavaScript.
    submission_token: one per form, kept after a validation error, so sending the same form twice posts once.
    If the token itself was refused (an old form re-used with other details), a fresh token is issued.
--}}
@use('App\Models\BulkRequest')
@use('App\Models\CropListing')
@php
    $unitCode = (string) old('unit_code', 'kg');
    $today = CropListing::today();
    $latest = \Illuminate\Support\Carbon::parse($today)->addDays(BulkRequest::MAX_DAYS_AHEAD)->toDateString();
    $token = $errors->has('submission_token') ? $submissionToken : old('submission_token', $submissionToken);
    $fieldFor = fn (string $key) => $key === 'submission_token' ? 'bulk-request-form' : 'field-'.$key;
@endphp
<x-layouts.app :title="__('Post a bulk request')" narrow>
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/crop-listings.css').'?v='.@filemtime(public_path('css/crop-listings.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/bulk-requests.css').'?v='.@filemtime(public_path('css/bulk-requests.css')) }}">
    </x-slot:head>

    <x-ui.page-header :title="__('Post a bulk request')" :subtitle="__('Tell farmers what you need. Each farmer can send one offer for the whole amount, and you choose one.')">
        <x-slot:breadcrumbs>
            <a href="{{ route('marketplace.index') }}">{{ __('Marketplace') }}</a>
            <x-ui.icon name="chevron-right" size="14" />
            <a href="{{ route('bulk-requests.index', ['view' => 'mine']) }}">{{ __('Bulk requests') }}</a>
        </x-slot:breadcrumbs>
    </x-ui.page-header>

    <form method="POST" action="{{ route('bulk-requests.store') }}" class="stack stack-lg" id="bulk-request-form" tabindex="-1" data-listing-form>
        @csrf
        <input type="hidden" name="submission_token" value="{{ $token }}">

        @if ($errors->any())
            <x-ui.alert tone="danger" role="alert" tabindex="-1" data-error-summary
                :title="trans_choice('Please fix :count problem.|Please fix :count problems.', count($errors->all()), ['count' => count($errors->all())])">
                <ul class="listing-error-list">
                    @foreach ($errors->getMessages() as $key => $messages)
                        @foreach ($messages as $message)
                            <li><a href="#{{ $fieldFor($key) }}">{{ $message }}</a></li>
                        @endforeach
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <section class="listing-form__section" aria-labelledby="section-crop">
            <h2 class="t-title-2" id="section-crop">{{ __('1. Crop and quantity') }}</h2>
            <x-ui.field name="crop_name" :label="__('Crop')" maxlength="100" required
                :hint="__('The crop, and a variety if it matters, for example: Potato — Diamant')" />
            <div class="grid-2 listing-form__pair">
                <x-ui.field name="quantity" :label="__('Quantity')" inputmode="decimal" autocomplete="off" required
                    :hint="__('The whole amount you need, like 500')" />
                <x-ui.select name="unit_code" :label="__('Unit')" :options="CropListing::unitLabels()" :value="$unitCode" required />
            </div>
            <x-ui.select name="wanted_grade" :label="__('Sorting wanted')" :value="old('wanted_grade', '')"
                :options="['' => __('Any quality')] + BulkRequest::wantedGradeLabels()"
                :hint="__('Farmers can only offer a lot they marked with this sorting. Other quality needs go in the notes.')" />
        </section>

        <section class="listing-form__section" aria-labelledby="section-delivery">
            <h2 class="t-title-2" id="section-delivery">{{ __('2. Delivery') }}</h2>
            <x-ui.select name="delivery_method" :label="__('Delivery arrangement')" :value="old('delivery_method', 'farmer_arranged')"
                :options="CropListing::deliveryLabels()" required
                :hint="__('Farmers can only offer a lot that accepts this arrangement. You see the delivery charge when you review the order.')" />
            <x-ui.field name="public_area" :label="__('Delivery area')" maxlength="120" required
                :hint="__('Approximate area, like Motijheel, Dhaka. Not a street address: farmers can read it.')" />
            <x-ui.field name="needed_by" type="date" :label="__('Needed by')" :min="$today" :max="$latest" required
                :hint="__('Farmers can send offers until the end of this day (Bangladesh time). Format: YYYY-MM-DD.')" />
        </section>

        <section class="listing-form__section" aria-labelledby="section-optional">
            <h2 class="t-title-2" id="section-optional">{{ __('3. Optional') }}</h2>
            <x-ui.field name="target_price" :label="__('Target price per unit')" prefix="৳" inputmode="decimal" autocomplete="off" optional
                :hint="__('Taka for ONE unit (the unit chosen above). Only a guide: farmers may offer more or less.')" />
            <x-ui.textarea name="notes" :label="__('Notes').' ('.__('optional').')'" rows="3" maxlength="500"
                :hint="__('For example: medium size, packed in 50 kg bags, delivery before noon.')" />
        </section>

        <x-ui.alert tone="info" :title="__('Who can read this request?')">
            {{ __('Signed-in farmers can read the crop, quantity, sorting, delivery, area, date, target price and notes until the needed-by date. Your name and phone number are not shown. Only you see the offers.') }}
        </x-ui.alert>

        <div class="cluster">
            <x-ui.button type="submit" icon="upload" data-submit-once data-busy-label="{{ __('Posting…') }}">{{ __('Post request') }}</x-ui.button>
            <x-ui.button variant="tertiary" :href="route('bulk-requests.index', ['view' => 'mine'])">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>

    <x-slot:scripts><script src="{{ asset('js/crop-listings.js').'?v='.@filemtime(public_path('js/crop-listings.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
