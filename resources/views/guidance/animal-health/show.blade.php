{{--
    One animal health check (route guidance.animal-health.show, owner only). F17. Controller: AnimalHealthController@show.

    The urgency panel comes FIRST and is written by the application from the stored, rule-based urgency: it never
    depends on the AI. Every piece of AI text goes through AnimalHealthRecord::showsAiGuidance(), which is false for an
    emergency (never sent to the AI) and for a photo the AI said it could not use (that answer was dropped when saved).
    The AI text is printed with {{ }} only, so any HTML in it is shown as plain text and never runs.
--}}
@php
    use App\Services\AnimalHealthUrgencyService as Urgency;
    $reasons = Urgency::reasonTexts((array) $record->urgency_reasons);
    $contagious = in_array('possible_contagious_disease', (array) $record->urgency_reasons, true);
    // Shown once, only right after the same form was sent again with NEW answers that include an emergency sign, and only
    // on the page of the record it was made for. It is not saved: this check keeps its original answers and urgency.
    $notice = session('emergency_notice');
    $noticeShown = is_array($notice) && ($notice['record_id'] ?? null) === $record->id;
    $noticeCodes = $noticeShown ? (array) ($notice['reasons'] ?? []) : [];
    $noticeReasons = Urgency::reasonTexts($noticeCodes);
    $noticeContagious = in_array('possible_contagious_disease', $noticeCodes, true);
    $noticeVetUrl = route('vets.index', ['animal' => \App\Models\AnimalHealthRecord::VET_FILTERS[$notice['species'] ?? ''] ?? null]);
    $causes = $record->possibleCauses();
    // While the one-time emergency warning is on screen, older AI guidance and retry buttons stay hidden: only the vet matters now.
    $showBody = ! $noticeShown;
    $retryWait = $record->canRetry() ? $record->retryWaitSeconds() : 0;
@endphp
<x-layouts.app :title="__('Animal health check: :name', ['name' => $record->displayName()])">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/animal-health.css').'?v='.@filemtime(public_path('css/animal-health.css')) }}">
        {{-- While another request is still asking the AI service, look again every 5 seconds (no JavaScript needed). It
             stops by itself: after 120 seconds an attempt counts as stuck and the page no longer asks to be reloaded. --}}
        @if ($showBody && $record->isInProgress())<meta http-equiv="refresh" content="5">
        @elseif ($showBody && $retryWait > 0)<meta http-equiv="refresh" content="{{ $retryWait + 1 }}">@endif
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

        @error('retry')<x-ui.alert tone="warning" role="alert" class="mb-6">{{ $message }}</x-ui.alert>@enderror

        <div class="animal-health-layout">
            <div class="stack">
                @if ($noticeShown && $noticeReasons !== [])
                    <x-ui.alert tone="danger" role="alert" :title="__('Contact a veterinarian now')">
                        <p>{{ __('The answers you just sent again include emergency signs. This check was saved earlier with your first answers and has not been changed.') }}</p>
                        <ul class="animal-health-list mt-2">@foreach ($noticeReasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                        @if ($noticeContagious)
                            <p class="mt-2">{{ __('Contact a veterinarian or the Upazila Livestock Office promptly. Do not move or sell the affected animals until they have advised you. This does not confirm foot-and-mouth disease.') }}</p>
                        @endif
                        <p class="mt-2">{{ __('Do not wait. This warning is shown only once.') }}</p>
                        <div class="mt-2"><x-ui.button size="md" icon="stethoscope" :href="$noticeVetUrl">{{ __('Find a veterinarian') }}</x-ui.button></div>
                    </x-ui.alert>
                    <x-ui.alert tone="info" :title="__('Earlier guidance is hidden for now')">
                        {{ __('This check keeps the answers you sent first. Its AI guidance and retry buttons are hidden while this warning is shown. Reload the page to see them again.') }}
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

                @if ($showBody && $record->showsAiGuidance() && ($record->guidance['urgent_vet_advised'] ?? false) === true)
                    <x-ui.alert tone="danger" :title="__('The guidance also suggests seeing a veterinarian sooner')">
                        {{ __('Contact a veterinarian as soon as you can.') }}
                    </x-ui.alert>
                @endif

                <x-ui.alert tone="info">
                    {{ __('Guidance from this check is preliminary. It is not a confirmed diagnosis and does not replace a veterinarian.') }}
                </x-ui.alert>

                @unless ($record->isEmergency() || ! $showBody)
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
                    @elseif ($record->showsAiGuidance())
                        <x-ui.card class="stack">
                            <h2 class="t-title-3 animal-health-heading">
                                <x-ui.icon name="info" size="20" /> {{ __('AI-written guidance') }}
                                <x-ui.badge>{{ __('AI-generated') }}</x-ui.badge>
                            </h2>
                            <p class="t-callout t-muted">{{ __('Written by an AI service from your answers. It is preliminary guidance, not a diagnosis. We only check that the answer has the right format; we cannot check that it is medically correct.') }}</p>

                            @if ($summary = $record->guidanceSummary())
                                <p class="animal-health-text">{{ $summary }}</p>
                            @endif

                            @if (($record->guidance['photo_assessment'] ?? null) === 'relevant')
                                <p class="t-callout t-muted">{{ __('The AI used your photo as supporting information only.') }}</p>
                            @endif
                        </x-ui.card>

                        <x-ui.card class="stack stack-sm">
                            <h2 class="t-title-3 animal-health-heading"><x-ui.icon name="circle-help" size="20" /> {{ __('Possible causes') }}</h2>
                            @if ($causes !== [])
                                <p class="t-callout t-muted">{{ __('These are possibilities to discuss with a veterinarian, most likely first. None of them is confirmed.') }}</p>
                                <ol class="animal-health-problems">
                                    @foreach ($causes as $cause)
                                        <li class="stack stack-sm animal-health-text">
                                            <p><strong>{{ $cause['name'] }}</strong></p>
                                            <p><span class="t-muted">{{ __('Signs that fit') }}:</span> {{ $cause['matching_signs'] }}</p>
                                        </li>
                                    @endforeach
                                </ol>
                            @else
                                <p class="t-callout t-muted">{{ __('No possible cause could be named from this information. A veterinarian must examine the animal.') }}</p>
                            @endif
                        </x-ui.card>

                        @foreach ([
                            ['safe_care', __('What you can do while you wait for the veterinarian'), 'leaf'],
                            ['warning_signs', __('Contact a veterinarian immediately if you see'), 'triangle-alert'],
                            ['limitations', __('What this guidance cannot tell you'), 'info'],
                        ] as [$key, $heading, $icon])
                            @if ($items = $record->guidanceList($key))
                                <x-ui.card class="stack stack-sm">
                                    <h2 class="t-title-3 animal-health-heading"><x-ui.icon :name="$icon" size="20" /> {{ $heading }}</h2>
                                    <ul class="animal-health-list animal-health-text">@foreach ($items as $item)<li>{{ $item }}</li>@endforeach</ul>
                                </x-ui.card>
                            @endif
                        @endforeach
                    @elseif ($record->isInProgress())
                        <x-ui.alert tone="info" role="status" :title="__('Preparing your guidance')">
                            {{ __('This can take up to half a minute. This page will check again by itself.') }}
                            <div class="mt-2"><x-ui.button size="md" variant="secondary" :href="route('guidance.animal-health.show', $record)">{{ __('Check now') }}</x-ui.button></div>
                        </x-ui.alert>
                    @else
                        @if ($record->status === \App\Models\AnimalHealthRecord::STATUS_PENDING)
                            <x-ui.alert tone="info" :title="__('Guidance has not been generated yet')">
                                {{ __('Your answers have been saved. The advice above still applies.') }}
                            </x-ui.alert>
                        @else
                            <x-ui.alert tone="warning" :title="__('Guidance could not be generated')">
                                {{ $record->failureMessage() }} {{ __('The advice above still applies.') }}
                            </x-ui.alert>
                        @endif

                        @if ($record->canRetry())
                            {{-- The server still checks the wait on every request (retryRefusal); this only shows it first. --}}
                            <form method="POST" action="{{ route('guidance.animal-health.retry', $record) }}" class="cluster">
                                @csrf
                                <x-ui.button type="submit" icon="stethoscope" :disabled="$retryWait > 0">{{ __('Try again') }}</x-ui.button>
                                <span class="t-callout t-muted">
                                    @if ($retryWait > 0)
                                        {{ trans_choice('You can try again in :count second. This page will update by itself.|You can try again in :count seconds. This page will update by itself.', $retryWait, ['count' => $retryWait]) }}
                                    @endif
                                    {{ trans_choice(':count try left for this request.|:count tries left for this request.', $record->attemptsLeft(), ['count' => $record->attemptsLeft()]) }}
                                </span>
                            </form>
                        @else
                            <p class="t-callout t-muted">{{ __('No more tries are left for this request. You can make a new request.') }}</p>
                        @endif
                    @endif
                @endunless

                {{-- A secondary action, after the guidance. Hidden with the older guidance while the one-time emergency warning shows. --}}
                @if ($showBody)
                    <x-ui.card class="stack stack-sm">
                        <h2 class="t-title-3 animal-health-heading"><x-ui.icon name="pencil" size="20" /> {{ __('Keep a treatment record') }}</h2>
                        <p class="t-callout t-muted">{{ __('This is only for your own notes: it does not book a veterinarian and does not treat your animal. It opens your treatment history form with your animal and your own description filled in. Nothing is saved until you write the treatment and press Save.') }}</p>
                        <form method="POST" action="{{ route('guidance.animal-health.treatment', $record) }}">
                            @csrf
                            <x-ui.button type="submit" size="md" variant="secondary" icon="plus">{{ __('Start a treatment record') }}</x-ui.button>
                        </form>
                    </x-ui.card>
                @endif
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
                </dl>
                @if ($record->photo_path !== null)
                    <figure class="animal-health-photo">
                        <x-ui.large-photo :src="$record->photoUrl()" :alt="__('The animal photo you added')" loading="lazy" />
                        <figcaption class="t-caption t-muted">
                            {{ __('Your photo. Only you can see it on this website.') }}
                            @if ($record->isEmergency())
                                {{ __('Because this is an emergency, no AI guidance was requested and the photo was not sent to an AI service.') }}
                            @else
                                {{ __('When AI guidance is requested, this photo may be sent to an AI service (Google Gemini) together with your answers.') }}
                            @endif
                        </figcaption>
                    </figure>
                @else
                    <p class="t-caption t-muted">{{ __('No photo was added.') }}</p>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
