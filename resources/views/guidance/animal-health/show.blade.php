{{--
    One animal health check (route guidance.animal-health.show, owner only). F17. Controller: AnimalHealthController@show.

    The urgency panel comes FIRST and is written by the application from the stored, rule-based urgency: it never
    depends on the AI. An emergency was never sent to the AI ("skipped"). Showing the AI guidance itself, retry and the
    private photo come in F17 T5. The private photo path is never printed.
--}}
@php
    use App\Services\AnimalHealthUrgencyService as Urgency;
    $reasons = Urgency::reasonTexts((array) $record->urgency_reasons);
    $contagious = in_array('possible_contagious_disease', (array) $record->urgency_reasons, true);
    // Shown once, only right after the same form was sent again with NEW answers that include an emergency sign.
    // It is not saved: this check keeps its original answers and urgency.
    $notice = session('emergency_notice');
    $noticeReasons = is_array($notice) ? Urgency::reasonTexts((array) ($notice['reasons'] ?? [])) : [];
    $noticeVetUrl = route('vets.index', ['animal' => \App\Models\AnimalHealthRecord::VET_FILTERS[$notice['species'] ?? ''] ?? null]);
@endphp
<x-layouts.app :title="__('Animal health check: :name', ['name' => $record->displayName()])">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/animal-health.css').'?v='.@filemtime(public_path('css/animal-health.css')) }}">
        {{-- While another request is still asking the AI service, look again every 5 seconds (no JavaScript needed). --}}
        @if ($record->isInProgress())<meta http-equiv="refresh" content="5">@endif
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Animal health check: :name', ['name' => $record->displayName()])" class="animal-health-text">
            <x-slot:breadcrumbs>
                <a href="{{ route('health.index') }}">{{ __('Crop and animal health') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('guidance.animal-health.index') }}">{{ __('My animal health checks') }}</a>
            </x-slot:breadcrumbs>
            <x-slot:actions>
                <x-ui.button size="md" icon="plus" :href="route('guidance.animal-health.create')">{{ __('New animal check') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <p class="cluster mb-6">
            <x-ui.badge :tone="$record->statusTone()">{{ $record->statusLabel() }}</x-ui.badge>
            <span class="t-callout t-muted">
                <time datetime="{{ $record->created_at->toIso8601String() }}">{{ __('Requested :date', ['date' => $record->requestedAtForDisplay()]) }}</time>
            </span>
        </p>

        <div class="animal-health-layout">
            <div class="stack">
                @if ($noticeReasons !== [])
                    <x-ui.alert tone="danger" role="alert" :title="__('Contact a veterinarian now')">
                        <p>{{ __('The answers you just sent again include emergency signs. This check was saved earlier with your first answers and has not been changed.') }}</p>
                        <ul class="animal-health-list mt-2">@foreach ($noticeReasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                        <p class="mt-2">{{ __('Do not wait. This warning is shown only once.') }}</p>
                        <div class="mt-2"><x-ui.button size="md" icon="stethoscope" :href="$noticeVetUrl">{{ __('Find a veterinarian') }}</x-ui.button></div>
                    </x-ui.alert>
                @endif

                @if ($record->isEmergency())
                    <x-ui.alert tone="danger" role="alert" :title="__('Contact a veterinarian now')">
                        @if ($reasons !== [])<ul class="animal-health-list">@foreach ($reasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>@endif
                        @if ($record->isSkipped())
                            <p class="mt-2">{{ __('Because of these signs, no AI guidance was requested, so you do not lose any time. Do not wait.') }}</p>
                        @endif
                        <div class="mt-2"><x-ui.button size="md" icon="stethoscope" :href="$record->vetDirectoryUrl()">{{ __('Find a veterinarian') }}</x-ui.button></div>
                    </x-ui.alert>
                @else
                    <x-ui.alert tone="warning" :title="__('A veterinarian should examine this animal')">
                        @if ($reasons !== [])<ul class="animal-health-list">@foreach ($reasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>@endif
                        <p class="mt-2">{{ __('This check cannot tell that your animal is safe. If it gets worse, or you see any emergency sign, contact a veterinarian immediately.') }}</p>
                        <div class="mt-2"><x-ui.button size="md" variant="secondary" icon="stethoscope" :href="$record->vetDirectoryUrl()">{{ __('Find a veterinarian') }}</x-ui.button></div>
                    </x-ui.alert>
                @endif

                @if ($contagious)
                    <x-ui.alert tone="warning" :title="__('Possible contagious disease: take precautions')">
                        {{ __('Contact a veterinarian or the Upazila Livestock Office promptly. Do not move or sell the affected animals until they have advised you. This does not confirm foot-and-mouth disease.') }}
                    </x-ui.alert>
                @endif

                @if ($record->isCompleted() && ($record->guidance['urgent_vet_advised'] ?? false) === true)
                    <x-ui.alert tone="danger" :title="__('The guidance also suggests seeing a veterinarian sooner')">
                        {{ __('Contact a veterinarian as soon as you can.') }}
                    </x-ui.alert>
                @endif

                <x-ui.alert tone="info">
                    {{ __('Guidance from this check is preliminary. It is not a confirmed diagnosis and does not replace a veterinarian.') }}
                </x-ui.alert>

                @unless ($record->isSkipped())
                    @if ($record->isCompleted() && $record->photoWasUnusable())
                        {{-- No AI content was kept for this answer (see AnimalHealthService::withoutUnusablePhotoContent). --}}
                        <x-ui.alert tone="warning" :title="__('The photo could not be used')">
                            {{ $record->guidance['photo_assessment'] === 'not_the_animal'
                                ? __('The photo does not seem to show your cow or goat, so no AI guidance is given for this check.')
                                : __('The photo was not clear enough to judge, so no AI guidance is given for this check.') }}
                        </x-ui.alert>
                        <x-ui.card class="stack stack-sm">
                            <h2 class="t-title-3">{{ __('What you can do now') }}</h2>
                            <ul class="animal-health-list">
                                <li>{{ __('Contact a veterinarian. The advice above is based on the signs you reported.') }}</li>
                                <li>{{ __('Keep the animal calm, in the shade, with clean drinking water within reach.') }}</li>
                                <li>{{ __('If it is easy and safe, make a new check with a clear photo of the animal. Do not delay calling a veterinarian for this.') }}</li>
                            </ul>
                        </x-ui.card>
                    @elseif ($record->isCompleted())
                        <x-ui.alert tone="success" role="status" :title="__('Guidance is ready')">
                            {{ __('Guidance for this check has been made and saved. Showing it on this page is still being built.') }}
                        </x-ui.alert>
                    @elseif ($record->isInProgress())
                        <x-ui.alert tone="info" role="status" :title="__('Preparing your guidance')">
                            {{ __('This can take up to half a minute. This page will check again by itself.') }}
                        </x-ui.alert>
                    @elseif ($record->isFailed() || $record->isStuck())
                        <x-ui.alert tone="info" :title="__('Guidance could not be generated')">
                            {{ __('Your answers have been saved. The advice above still applies. Trying again is still being built.') }}
                        </x-ui.alert>
                    @else
                        <x-ui.alert tone="info" :title="__('Guidance has not been generated yet')">
                            {{ __('Your answers have been saved. The advice above still applies.') }}
                        </x-ui.alert>
                    @endif
                @endunless
            </div>

            <x-ui.card class="stack">
                <h2 class="t-title-3">{{ __('What you told us') }}</h2>
                <dl class="animal-health-facts">
                    <div><dt>{{ __('Animal') }}</dt><dd>{{ $record->speciesLabel() }}</dd></div>
                    @if ($record->animal_label !== null)
                        <div><dt>{{ __('Name or tag') }}</dt><dd class="animal-health-text">{{ $record->animal_label }}</dd></div>
                    @endif
                    <div><dt>{{ __('Age') }}</dt><dd>{{ $record->ageGroupLabel() }}</dd></div>
                    <div><dt>{{ __('Signs you can see') }}</dt><dd>
                        @if ($signs = $record->symptomLabels())
                            <ul class="animal-health-list">@foreach ($signs as $sign)<li>{{ $sign }}</li>@endforeach</ul>
                        @else
                            {{ __('No sign was ticked.') }}
                        @endif
                    </dd></div>
                    <div><dt>{{ __('How long has this been going on?') }}</dt><dd>{{ $record->durationLabel() }}</dd></div>
                    <div><dt>{{ __('Eating') }}</dt><dd>{{ $record->eatingLabel() }}</dd></div>
                    <div><dt>{{ __('Drinking') }}</dt><dd>{{ $record->drinkingLabel() }}</dd></div>
                    <div><dt>{{ __('Describe what you see') }}</dt><dd class="animal-health-text animal-health-text--lines">{{ $record->description }}</dd></div>
                    <div><dt>{{ __('Photo') }}</dt><dd>{{ $record->photo_path !== null ? __('A photo was added. Only you can see it.') : __('No photo was added.') }}</dd></div>
                </dl>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
