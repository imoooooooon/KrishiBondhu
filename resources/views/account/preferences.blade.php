{{-- Preferences (route preferences.edit). F24: low-data mode. The language and theme switches are in the top bar. --}}
<x-layouts.app :title="__('Preferences')" narrow>
    <x-ui.page-header :title="__('Preferences')" :subtitle="__('Choose how Krishi Bondhu works on your phone or computer.')">
        <x-slot:breadcrumbs><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" role="status" class="mb-4">{{ session('status') }}</x-ui.alert>
    @endif

    <form method="POST" action="{{ route('preferences.update') }}" class="stack">
        @csrf @method('PATCH')
        <x-ui.card class="stack">
            <fieldset class="fieldset" id="field-low_data_mode" aria-describedby="low-data-help{{ $errors->has('low_data_mode') ? ' low-data-error' : '' }}">
                <legend class="field__label">{{ __('Low-data mode') }}</legend>
                <p class="t-muted" id="low-data-help">{{ __('Use this when your internet is slow or your data is limited. Photos load in a small size, and you can open the full photo when you need it.') }}</p>
                <x-ui.checkbox type="radio" name="low_data_mode" value="1" :checked="$user->low_data_mode" :label="__('On: small photos, less data')" />
                <x-ui.checkbox type="radio" name="low_data_mode" value="0" :checked="! $user->low_data_mode" :label="__('Off: full photos')" />
                @error('low_data_mode')<p class="field__error" id="low-data-error"><x-ui.icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
            </fieldset>
            <p class="t-caption t-muted">{{ __('This changes only the photos you see. Photos you upload keep their full quality.') }}</p>
        </x-ui.card>
        <div><x-ui.button type="submit">{{ __('Save changes') }}</x-ui.button></div>
    </form>
</x-layouts.app>
