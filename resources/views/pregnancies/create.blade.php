{{-- F10 pregnancy registration. --}}
<x-layouts.app :title="__('Register pregnancy')" narrow>
    <x-ui.page-header :title="__('Register pregnancy')" :subtitle="$cattle->title()">
        <x-slot:breadcrumbs>
            <a href="{{ route('cattle.show', $cattle) }}">{{ $cattle->title() }}</a>
        </x-slot:breadcrumbs>
    </x-ui.page-header>

    <form method="POST" action="{{ route('cattle.pregnancies.store', $cattle) }}" class="stack stack-lg">
        @csrf
        @if ($errors->any())
            <x-ui.alert tone="danger" role="alert" :title="__('Please review the form.')">
                <ul>
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif
        <x-ui.field name="checked_on" type="date" :label="__('Check date')" :value="$today" :max="$today" required />

        <x-ui.field name="expected_calving_on" type="date" :label="__('Expected calving date')"
            optional :hint="__('Required when pregnancy is confirmed.')" />
        <x-ui.field name="next_check_on" type="date" :label="__('Next checkup date')" optional />

        <fieldset class="fieldset" id="field-status">
            <legend class="field__label">{{ __('Pregnancy status') }}</legend>
            <div class="check-grid">
                @foreach (['pending' => __('Pending'), 'confirmed' => __('Confirmed'), 'not_pregnant' => __('Not pregnant')] as $value => $label)
                    <x-ui.checkbox type="radio" name="status" :value="$value" :label="$label"
                        :checked="old('status', 'pending') === $value" required />
                @endforeach
            </div>
            @error('status')<p class="field__error">{{ $message }}</p>@enderror
        </fieldset>

        <div class="field">
            <label class="field__label" for="field-notes">{{ __('Notes') }} ({{ __('optional') }})</label>
            <textarea id="field-notes" name="notes" class="input" rows="4" maxlength="2000" @error('notes') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
            @error('notes')<p class="field__error">{{ $message }}</p>@enderror
        </div>

        <x-ui.select name="insemination_record_id" :label="__('Insemination record (optional)')"
            :options="$inseminationOptions" :hint="__('Link a previous insemination for this animal, if known.')" />

        <div class="cluster">
            <x-ui.button type="submit">{{ __('Save pregnancy record') }}</x-ui.button>
            <x-ui.button variant="tertiary" :href="route('cattle.show', $cattle)">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
