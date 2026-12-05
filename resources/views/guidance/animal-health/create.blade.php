{{--
    "Check an animal" form (route guidance.animal-health.create, Farmer role). F17. Controller: AnimalHealthController@create.
    The emergency signs are shown BEFORE the form, so a farmer never has to submit anything to learn to call a vet now.
    The same signs decide the urgency on the server (AnimalHealthUrgencyService). A photo file cannot be kept after a
    validation error (browsers do not allow it), so the farmer is asked to choose it again.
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

    <x-ui.alert tone="danger" class="mb-6" :title="__('Contact a veterinarian now, without waiting, if the animal:')">
        <ul class="animal-health-list">
            <li>{{ __('is breathing very hard, with its mouth open or tongue out') }}</li>
            <li>{{ __('cannot stand up') }}</li>
            <li>{{ __('has a belly that suddenly swelled up') }}</li>
            <li>{{ __('is young, or you are not sure how old it is, has diarrhoea and is severely weak') }}</li>
            <li>{{ __('is bleeding heavily and the bleeding does not stop') }}</li>
        </ul>
        <div class="mt-2"><x-ui.button size="md" variant="secondary" icon="stethoscope" :href="route('vets.index')">{{ __('Find a veterinarian') }}</x-ui.button></div>
    </x-ui.alert>

    @if ($errors->any())
        <x-ui.alert tone="danger" role="alert" tabindex="-1" class="mb-6" :title="__('Please check the marked fields.')">
            {{ $errors->first('submission_token') ?: __('Your answers are still here. If you chose a photo, please choose it again.') }}
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ route('guidance.animal-health.store') }}" enctype="multipart/form-data" class="animal-health-form stack stack-lg" aria-label="{{ __('Check an animal') }}">
        @csrf
        <input type="hidden" name="submission_token" value="{{ $submissionToken }}">

        <section class="animal-health-form__section" aria-labelledby="section-animal">
            <h2 class="t-title-2" id="section-animal">{{ __('1. Your animal') }}</h2>
            <x-ui.select name="species" :label="__('Animal')" :options="Record::choiceLabels(Record::SPECIES)" :placeholder="__('Choose one')" required />
            <x-ui.field name="animal_label" :label="__('Name or tag').' ('.__('optional').')'" maxlength="60"
                :hint="__('So you can find this check later. For example: Lali, or tag 12. We do not put it in the request to the AI service.')" />
            <x-ui.select name="age_group" :label="__('Age')" :options="Record::choiceLabels(Record::AGE_GROUPS)" :placeholder="__('Choose one')" required />
        </section>

        <section class="animal-health-form__section" aria-labelledby="section-signs">
            <h2 class="t-title-2" id="section-signs">{{ __('2. What you see') }}</h2>
            <fieldset class="stack stack-sm" aria-describedby="symptoms-hint @error('symptoms') symptoms-error @enderror @error('symptoms.*') symptoms-error @enderror">
                <legend class="field__label">{{ __('Signs you can see') }} <span class="field__optional">({{ __('tick all that apply') }})</span></legend>
                <p class="field__hint" id="symptoms-hint">{{ __('Leave a sign unticked if you have not seen it or are not sure. An unticked sign does not mean the animal is fine.') }}</p>
                <div class="animal-health-checklist">
                    @foreach (Record::SYMPTOMS as $code => $label)
                        <x-ui.checkbox name="symptoms[]" :value="$code" :label="__($label)" />
                    @endforeach
                </div>
                @if ($errors->has('symptoms') || $errors->has('symptoms.*'))
                    <p class="field__error" id="symptoms-error"><x-ui.icon name="circle-alert" size="16" />{{ $errors->first('symptoms') ?: $errors->first('symptoms.*') }}</p>
                @endif
            </fieldset>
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

        <x-ui.alert tone="info" :title="__('What is stored and what is sent')">
            <p>{{ __('Stored here: your check and the optional photo are kept privately on this website, and only you can see them.') }}</p>
            <p class="mt-2">{{ __('Sent to Google Gemini: unless an emergency sign is ticked, the signs you tick, the age, the answers about time, eating and drinking, your description and the optional photo are sent to an AI service to write the guidance. We do not put your account name, phone number, email or the animal\'s name or tag in that request. If an emergency sign is ticked, nothing is sent and you are told to contact a veterinarian now.') }}</p>
            <p class="mt-2">{{ __('Your description and a photo can contain personal details. Please do not write names, phone numbers or addresses, and do not send photos that show people.') }}</p>
        </x-ui.alert>

        <div class="cluster">
            <x-ui.button type="submit" icon="stethoscope">{{ __('Check my animal') }}</x-ui.button>
            <x-ui.button variant="tertiary" :href="route('guidance.animal-health.index')">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
