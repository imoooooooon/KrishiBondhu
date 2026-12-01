{{--
    "Check a crop problem" form (route guidance.crop-health.create, Farmer role). F16. Controller: CropHealthController@create.
    Saves the assessment as "waiting". The AI guidance itself is added in F16 T4, so the page does not promise it yet.
    A photo file cannot be kept after a validation error (browsers do not allow it), so the farmer is asked to choose it again.
--}}
<x-layouts.app :title="__('Check a crop problem')" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/crop-health.css').'?v='.@filemtime(public_path('css/crop-health.css')) }}"></x-slot:head>

    <x-ui.page-header :title="__('Check a crop problem')"
        :subtitle="__('Add one photo of the sick crop and describe what you see. You will get preliminary guidance, not a confirmed diagnosis.')">
        <x-slot:breadcrumbs>
            <a href="{{ route('health.index') }}">{{ __('Crop and animal health') }}</a>
            <x-ui.icon name="chevron-right" size="14" />
            <a href="{{ route('guidance.crop-health.index') }}">{{ __('My crop health checks') }}</a>
        </x-slot:breadcrumbs>
    </x-ui.page-header>

    @if ($errors->any())
        <x-ui.alert tone="danger" role="alert" tabindex="-1" class="mb-6" :title="__('Please check the marked fields.')">
            {{ $errors->first('submission_token') ?: __('Your answers are still here. Please choose the photo again.') }}
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ route('guidance.crop-health.store') }}" enctype="multipart/form-data" class="crop-health-form" aria-label="{{ __('Check a crop problem') }}">
        @csrf
        <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
        <fieldset class="stack stack-lg">
            <section class="crop-health-form__section" aria-labelledby="section-crop">
                <h2 class="t-title-2" id="section-crop">{{ __('1. Your crop') }}</h2>
                <x-ui.field name="crop_name" :label="__('Crop name')" maxlength="100" required
                    :hint="__('For example: Boro rice, potato, tomato, brinjal.')" />
                <x-ui.select name="crop_stage" :label="__('Crop stage')" :options="\App\Models\CropHealthRecord::cropStageLabels()"
                    :placeholder="__('Choose one')" required />
            </section>

            <section class="crop-health-form__section" aria-labelledby="section-problem">
                <h2 class="t-title-2" id="section-problem">{{ __('2. The problem') }}</h2>
                <p class="t-callout t-muted">{{ __('Choose “Not sure” if you cannot tell.') }}</p>
                <x-ui.select name="affected_part" :label="__('Which part looks sick?')" :options="\App\Models\CropHealthRecord::affectedPartLabels()"
                    :placeholder="__('Choose one')" required />
                <x-ui.select name="spread" :label="__('How much of the field is affected?')" :options="\App\Models\CropHealthRecord::spreadLabels()"
                    :placeholder="__('Choose one')" required />
                <x-ui.textarea name="description" :label="__('Describe what you see')" rows="4" maxlength="2000" required
                    :hint="__('For example: brown spots with yellow edges on the lower leaves, started after heavy rain.')" />
            </section>

            <section class="crop-health-form__section" aria-labelledby="section-photo">
                <h2 class="t-title-2" id="section-photo">{{ __('3. Crop photo') }}</h2>
                <div class="field">
                    <label class="field__label" for="field-photo">{{ __('Photo of the sick crop') }}</label>
                    <input id="field-photo" name="photo" type="file" class="input crop-health-file" accept="image/jpeg,image/png"
                        aria-describedby="field-photo-hint @error('photo') field-photo-error @enderror" @error('photo') aria-invalid="true" @enderror required>
                    <p class="field__hint" id="field-photo-hint">{{ __('One clear JPG or PNG photo of the sick part, up to 5 MB. Only you can see it.') }}</p>
                    @error('photo')<p class="field__error" id="field-photo-error"><x-ui.icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                </div>
            </section>

            <x-ui.alert tone="info">
                {{ __('Your check and photo are saved privately. When AI guidance is switched on, your crop details and photo will be sent to an AI service (Google Gemini) to write the guidance. Your name and phone number are not sent.') }}
            </x-ui.alert>

            <div class="cluster">
                <x-ui.button type="submit" icon="bug">{{ __('Save my check') }}</x-ui.button>
                <x-ui.button variant="tertiary" :href="route('guidance.crop-health.index')">{{ __('Cancel') }}</x-ui.button>
            </div>
        </fieldset>
    </form>
</x-layouts.app>
