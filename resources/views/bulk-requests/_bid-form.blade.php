{{--
    F2: a farmer's offer form on a request. $bulkRequest, $eligibleLots (the farmer's own lots that can fill it),
    $submissionToken. Quantity, unit and delivery are shown but are NOT form fields: the server takes them from
    the request. The farmer only chooses the lot, the price per unit, the earliest supply date and a note.
--}}
@use('App\Models\CropListing')
@php
    $unit = $bulkRequest->unitLabel();
    $lotOptions = $eligibleLots->mapWithKeys(fn (CropListing $lot) => [$lot->id => implode(' · ', [
        $lot->crop_name,
        __(':quantity :unit available', ['quantity' => $lot->quantityForDisplay(), 'unit' => $lot->unitLabel()]),
        __('listed at ৳:price per :unit', ['price' => CropListing::localiseDigits(CropListing::trimDecimal((string) $lot->price_per_unit)), 'unit' => $lot->unitLabel()]),
        $lot->qualityGradeLabel(),
    ])])->all();
    $token = $errors->has('submission_token') ? $submissionToken : old('submission_token', $submissionToken);
    $fieldFor = fn (string $key) => in_array($key, ['crop_listing_id', 'unit_price', 'available_on', 'note'], true) ? 'field-'.$key : 'offer-form';
@endphp
<form method="POST" action="{{ route('bulk-requests.bids.store', $bulkRequest) }}" class="card stack" id="offer-form" tabindex="-1" data-listing-form>
    @csrf
    <input type="hidden" name="submission_token" value="{{ $token }}">

    <h2 class="t-title-2">{{ __('Send your offer') }}</h2>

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

    <x-ui.alert tone="info" :title="__('You offer the whole request')">
        {{ __(':quantity :unit, :delivery, to :area, available by :date at the latest.', [
            'quantity' => $bulkRequest->quantityForDisplay(), 'unit' => $unit, 'delivery' => $bulkRequest->deliveryLabel(),
            'area' => $bulkRequest->public_area, 'date' => $bulkRequest->neededByForDisplay(),
        ]) }}
    </x-ui.alert>

    <x-ui.select name="crop_listing_id" :label="__('Your crop lot')" :options="$lotOptions" :placeholder="__('Choose a lot')" required
        :hint="__('Only your published lots that have enough quantity, the same unit, this delivery arrangement and the wanted sorting are listed. The buyer asked for: :crop.', ['crop' => $bulkRequest->crop_name])" />

    <x-ui.field name="unit_price" :label="__('Your price per :unit', ['unit' => $unit])" prefix="৳" inputmode="decimal" autocomplete="off" required
        :hint="__('Taka for ONE :unit, not the total. The buyer sees the total for :quantity :unit.', ['unit' => $unit, 'quantity' => $bulkRequest->quantityForDisplay()])" />

    <x-ui.field name="available_on" type="date" :label="__('Available from')" :min="CropListing::today()" :max="$bulkRequest->needed_by->toDateString()" required
        :hint="__('The earliest day you can supply it, on or before :date.', ['date' => $bulkRequest->neededByForDisplay()])" />

    <x-ui.textarea name="note" :label="__('Note to the buyer').' ('.__('optional').')'" rows="2" maxlength="500"
        :hint="__('For example: packed in 50 kg bags; truck loading from the farm road.')" />

    <x-ui.alert tone="warning" :title="__('Offers are final')">
        {{ __('You cannot change or withdraw an offer after sending it. If the buyer selects it, nothing is reserved until the buyer turns it into an order; then the quantity is taken from your lot.') }}
    </x-ui.alert>

    <div class="cluster">
        <x-ui.button type="submit" icon="hand-coins" data-submit-once data-busy-label="{{ __('Sending…') }}">{{ __('Send offer') }}</x-ui.button>
    </div>
</form>
