{{--
    "Check a crop problem" form (route guidance.crop-health.create, Farmer role). F16. Controller: CropHealthController@create.
    Not working yet: the fields are disabled and there is no submit button until submitting is built (F16 T3).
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

    <x-ui.alert tone="info" class="mb-6" :title="__('Not available yet')">
        {{ __('Sending a crop problem for guidance is still being built. You can see the questions below, but you cannot send them yet.') }}
    </x-ui.alert>

    <form class="crop-health-form" aria-label="{{ __('Check a crop problem') }}">
        <fieldset disabled class="stack stack-lg">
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
                        aria-describedby="field-photo-hint" required>
                    <p class="field__hint" id="field-photo-hint">{{ __('One clear JPG or PNG photo of the sick part, up to 5 MB. Only you can see it.') }}</p>
                </div>
            </section>
        </fieldset>
    </form>

    <div class="cluster mt-6">
        <x-ui.button variant="secondary" :href="route('guidance.crop-health.index')">{{ __('Back to my crop health checks') }}</x-ui.button>
    </div>
</x-layouts.app>
