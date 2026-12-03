{{--
    "Check an animal" form (route guidance.animal-health.create, Farmer role). F17. Controller: AnimalHealthController@create.
    Not working yet: the fields are disabled and there is no submit button until the reviewed urgency rules are
    connected (F17 T4), because an assessment may only be saved together with its urgency. The symptom checklist is
    added at the same time. A photo file cannot be kept after a validation error (browsers do not allow it).
--}}
@php use App\Models\AnimalHealthRecord as Record; @endphp
<x-layouts.app :title="__('Check an animal')" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/animal-health.css').'?v='.@filemtime(public_path('css/animal-health.css')) }}"></x-slot:head>

    <x-ui.page-header :title="__('Check an animal')"
        :subtitle="__('Tell us what you see in your cow or goat. You will get preliminary guidance, not a confirmed diagnosis.')">
        <x-slot:breadcrumbs>
            <a href="{{ route('health.index') }}">{{ __('Crop and animal health') }}</a>
            <x-ui.icon name="chevron-right" size="14" />
            <a href="{{ route('guidance.animal-health.index') }}">{{ __('My animal health checks') }}</a>
        </x-slot:breadcrumbs>
    </x-ui.page-header>

    <x-ui.alert tone="warning" class="mb-6" :title="__('Is your animal seriously ill?')">
        {{ __('Do not wait for this guidance. Contact a veterinarian now.') }}
        <div class="mt-2"><x-ui.button size="md" variant="secondary" icon="stethoscope" :href="route('vets.index')">{{ __('Find a veterinarian') }}</x-ui.button></div>
    </x-ui.alert>

    <x-ui.alert tone="info" class="mb-6" :title="__('Not available yet')">
        {{ __('Sending an animal check for guidance is still being built. You can see the questions below, but you cannot send them yet.') }}
    </x-ui.alert>

    @if ($errors->any())
        <x-ui.alert tone="danger" role="alert" tabindex="-1" class="mb-6" :title="__('Please check the marked fields.')">
            {{ $errors->first('submission_token') ?: __('Your answers are still here. If you chose a photo, please choose it again.') }}
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ route('guidance.animal-health.store') }}" enctype="multipart/form-data" class="animal-health-form" aria-label="{{ __('Check an animal') }}">
        @csrf
        <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
        <fieldset disabled class="stack stack-lg">
            <section class="animal-health-form__section" aria-labelledby="section-animal">
                <h2 class="t-title-2" id="section-animal">{{ __('1. Your animal') }}</h2>
                <x-ui.select name="species" :label="__('Animal')" :options="Record::choiceLabels(Record::SPECIES)" :placeholder="__('Choose one')" required />
                <x-ui.field name="animal_label" :label="__('Name or tag').' ('.__('optional').')'" maxlength="60"
                    :hint="__('So you can find this check later. For example: Lali, or tag 12.')" />
                <x-ui.select name="age_group" :label="__('Age')" :options="Record::choiceLabels(Record::AGE_GROUPS)" :placeholder="__('Choose one')" required />
            </section>

            <section class="animal-health-form__section" aria-labelledby="section-signs">
                <h2 class="t-title-2" id="section-signs">{{ __('2. What you see') }}</h2>
                <p class="t-callout t-muted">{{ __('Choose “Not sure” if you cannot tell.') }}</p>
                <x-ui.select name="symptom_duration" :label="__('How long has this been going on?')" :options="Record::choiceLabels(Record::DURATIONS)" :placeholder="__('Choose one')" required />
                <x-ui.select name="eating" :label="__('Eating')" :options="Record::choiceLabels(Record::EATING)" :placeholder="__('Choose one')" required />
                <x-ui.select name="drinking" :label="__('Drinking')" :options="Record::choiceLabels(Record::DRINKING)" :placeholder="__('Choose one')" required />
                <x-ui.textarea name="description" :label="__('Describe what you see')" rows="4" maxlength="2000" required
                    :hint="__('For example: lying down more than usual, loose dung since yesterday, swelling on the left side.')" />
            </section>

            <section class="animal-health-form__section" aria-labelledby="section-photo">
                <h2 class="t-title-2" id="section-photo">{{ __('3. Photo') }} <span class="field__optional">({{ __('optional') }})</span></h2>
                <div class="field">
                    <label class="field__label" for="field-photo">{{ __('Photo of the animal') }}</label>
                    <input id="field-photo" name="photo" type="file" class="input animal-health-file" accept="image/jpeg,image/png"
                        aria-describedby="field-photo-hint @error('photo') field-photo-error @enderror" @error('photo') aria-invalid="true" @enderror>
                    <p class="field__hint" id="field-photo-hint">{{ __('A photo is optional. One JPG or PNG photo, up to 5 MB. Only you can see it.') }}</p>
                    @error('photo')<p class="field__error" id="field-photo-error"><x-ui.icon name="circle-alert" size="16" />{{ $message }}</p>@enderror
                </div>
            </section>
        </fieldset>
    </form>

    <div class="cluster mt-6">
        <x-ui.button variant="secondary" :href="route('guidance.animal-health.index')">{{ __('Back to my animal health checks') }}</x-ui.button>
    </div>
</x-layouts.app>
