{{--
    Select with label. :options is [value => label].
    <x-ui.select name="district" label="District" :options="$districts" placeholder="Choose a district" />
    With more than 5 choices the list that opens gets a search box (public/js/select-search.js). Without JavaScript
    it is a normal select. :keywords is an optional [value => words]: what the search looks in instead of the label.
--}}
@props(['name', 'label', 'options' => [], 'keywords' => [], 'value' => null, 'placeholder' => null, 'hint' => null, 'id' => null])
@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    $error = $errors->first($name);
    $selected = (string) old($name, $value);
    // Choices only: "All products" and similar empty values do not count.
    $searchable = collect($options)->keys()->reject(fn ($key) => (string) $key === '')->count() > 5;
    $describedBy = $error ? $id.'-error' : ($hint ? $id.'-hint' : null);
@endphp
<div class="field">
    <label class="field__label" for="{{ $id }}">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->class(['select']) }} @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error) aria-invalid="true" @endif @if ($searchable) data-select-search="{{ __('Type to search') }}" data-no-match="{{ __('Nothing matches. Check the spelling, or clear the search to see the whole list.') }}" @endif>
        @if ($placeholder)<option value="" disabled @selected($selected === '')>{{ $placeholder }}</option>@endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)@if ($searchable && isset($keywords[$optionValue])) data-keywords="{{ $keywords[$optionValue] }}"@endif>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($hint && ! $error)<p class="field__hint" id="{{ $id }}-hint">{{ $hint }}</p>@endif
    @if ($error)<p class="field__error" id="{{ $id }}-error"><x-ui.icon name="circle-alert" size="16" />{{ $error }}</p>@endif
</div>
