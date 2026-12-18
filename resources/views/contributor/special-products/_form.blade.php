{{--
    Special product fields, shared by "record" and "correct" (issue #71). No contributor, version or photo-path inputs:
    the server sets them. $special: the SpecialProduct being corrected, or null when recording a new one.
    $markets (only when recording): id => label. The market and the day cannot be corrected.
--}}
@use('App\Models\MarketPrice')
@use('App\Models\SpecialProduct')
@use('App\Models\CropListing')
@php
    $unit = (string) old('unit', $special?->unit ?? 'kg');
    $unitError = $errors->first('unit');
    $photoError = $errors->first('photo');
@endphp

@if ($errors->any())
    <x-ui.alert tone="danger" role="alert" tabindex="-1"
        :title="trans_choice('Please fix :count problem.|Please fix :count problems.', count($errors->all()), ['count' => count($errors->all())])">
        <ul class="stack stack-sm">
            @foreach ($errors->getMessages() as $key => $messages)
                @foreach ($messages as $message)
                    <li><a href="#field-{{ $key }}">{{ $message }}</a></li>
                @endforeach
            @endforeach
        </ul>
    </x-ui.alert>
@endif

@if ($special === null)
    <div class="grid-2">
        <x-ui.select name="market_id" :label="__('Market')" :options="$markets" :keywords="$marketWords" :placeholder="__('Choose a market')" required
            :hint="__('The market where you saw it.')" />
        <x-ui.field name="seen_on" type="date" :label="__('Day you saw it')" :value="MarketPrice::today()"
            :min="SpecialProduct::yesterday()" :max="MarketPrice::today()"
            :hint="__('Today or yesterday: a special product is news.')" />
    </div>
@endif

<x-ui.field name="title" :label="__('Headline')" :value="$special?->title" maxlength="80" required
    :hint="__('Short and catchy, in Bangla or English. For example: মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!')" />

<div class="grid-2">
    <x-ui.field name="product_name" :label="__('What is it?')" :value="$special?->product_name" maxlength="60" required
        :hint="__('For example: Hilsa, 30 kg or Camel meat.')" />
    <x-ui.select name="item_code" :label="__('Same product in the price list').' ('.__('optional').')'"
        :options="['' => __('Not in the list')] + MarketPrice::itemNames()" :keywords="MarketPrice::itemSearchWords()" :value="$special?->item_code"
        :hint="__('If you choose one, the page also shows the usual price of that product at this market.')" />
</div>

<div class="grid-2">
    <x-ui.field name="unit_price" :label="__('Price per unit')" prefix="৳" inputmode="decimal" autocomplete="off" required
        :value="$special ? CropListing::trimDecimal((string) $special->unit_price) : null"
        :hint="__('Like 5000 or 5000.50. For a whole fish or animal, choose “piece”.')" />

    <fieldset class="fieldset" id="field-unit" tabindex="-1">
        <legend class="field__label">{{ __('Unit') }}</legend>
        <div class="check-grid">
            @foreach (SpecialProduct::unitLabels() as $code => $label)
                <x-ui.checkbox type="radio" name="unit" :value="$code" :label="__('per :unit', ['unit' => $label])" :checked="$unit === $code" />
            @endforeach
        </div>
        @if ($unitError)
            <p class="field__error"><x-ui.icon name="circle-alert" size="16" />{{ $unitError }}</p>
        @endif
    </fieldset>
</div>

<x-ui.textarea name="story" :label="__('The story').' ('.__('optional').')'" :value="$special?->story" rows="3" maxlength="300"
    :hint="__('Who caught it, how big it is, how fast it sold. At most 300 characters.')" />

{{-- One optional photo. It is re-encoded on the server, so metadata such as the GPS location is removed. --}}
<div class="stack stack-sm">
    @if ($special?->hasPhoto())
        <div class="special-photo-current">
            <img src="{{ $special->photoUrl('thumb') }}" alt="{{ __('Current photo') }}" loading="lazy">
            <x-ui.checkbox name="remove_photo" value="1" :label="__('Remove this photo')" />
        </div>
    @endif
    <div class="field">
        <label class="field__label" for="field-photo">{{ $special?->hasPhoto() ? __('Replace with a new photo') : __('Photo') }} <span class="field__optional">({{ __('optional') }})</span></label>
        <input id="field-photo" name="photo" type="file" class="input special-file" accept="image/jpeg,image/png"
            aria-describedby="field-photo-hint @if ($photoError) field-photo-error @endif" @if ($photoError) aria-invalid="true" @endif>
        <p class="field__hint" id="field-photo-hint">{{ __('JPG or PNG, up to 5 MB. A good photo makes it the big picture on the home page.') }}</p>
        @if ($photoError)
            <p class="field__error" id="field-photo-error"><x-ui.icon name="circle-alert" size="16" />{{ $photoError }}</p>
        @endif
    </div>
    @if ($errors->any())
        <p class="t-callout t-muted">{{ __('If you chose a photo, please select it again. Your text is still here.') }}</p>
    @endif
</div>
