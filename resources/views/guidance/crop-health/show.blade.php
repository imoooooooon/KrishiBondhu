{{--
    One crop health check (route guidance.crop-health.show, owner only). F16. Controller: CropHealthController@show.

    Shows one of four states: in progress (the page reloads by itself), waiting, failed (with "Try again" when
    allowed) or ready (the guidance in sections). The AI text is printed with {{ }} only, so any HTML in it is shown
    as plain text and never runs. The fixed notice about preliminary guidance is always shown, whatever the AI wrote.
--}}
@php
    // The text sections of a ready result: [key in the saved guidance, heading, icon].
    $sections = [
        ['care_steps', __('What you can do now'), 'leaf'],
        ['prevention', __('How to prevent it next time'), 'sprout'],
        ['see_expert_when', __('When to contact an agriculture officer'), 'circle-help'],
        ['limitations', __('What this guidance cannot tell you'), 'triangle-alert'],
    ];
    $problems = $record->possibleProblems();
@endphp
<x-layouts.app :title="__('Crop health check for :crop', ['crop' => $record->crop_name])">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/crop-health.css').'?v='.@filemtime(public_path('css/crop-health.css')) }}">
        {{-- While another request is still asking the AI service, look again every 5 seconds (no JavaScript needed). --}}
        @if ($record->isInProgress())<meta http-equiv="refresh" content="5">@endif
    </x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Crop health check for :crop', ['crop' => $record->crop_name])" class="crop-health-text">
            <x-slot:breadcrumbs>
                <a href="{{ route('health.index') }}">{{ __('Crop and animal health') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('guidance.crop-health.index') }}">{{ __('My crop health checks') }}</a>
            </x-slot:breadcrumbs>
            <x-slot:actions>
                <x-ui.button size="md" icon="plus" :href="route('guidance.crop-health.create')">{{ __('New check') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <p class="cluster mb-6">
            <x-ui.badge :tone="$record->statusTone()">{{ $record->statusLabel() }}</x-ui.badge>
            <span class="t-callout t-muted">
                <time datetime="{{ $record->created_at->toIso8601String() }}">{{ __('Requested :date', ['date' => $record->requestedAtForDisplay()]) }}</time>
            </span>
        </p>

        @error('retry')<x-ui.alert tone="warning" role="alert" class="mb-6">{{ $message }}</x-ui.alert>@enderror

        <div class="crop-health-layout">
            <div class="stack">
                <x-ui.alert tone="info">
                    {{ __('Guidance from this check is preliminary. It is not a confirmed diagnosis. For a serious problem, contact your local agriculture officer.') }}
                </x-ui.alert>

                @if ($record->isCompleted())
                    @if (! $record->photoWasClear())
                        {{-- Fixed advice written by us: AI text about a photo it could not judge is not shown at all. --}}
                        <x-ui.alert tone="warning" :title="__('No possible problems could be named')">
                            {{ ($record->guidance['photo_quality'] ?? null) === 'not_a_crop'
                                ? __('The photo does not seem to show a crop.')
                                : __('The photo was not clear enough to judge.') }}
                        </x-ui.alert>
                        <x-ui.card class="stack stack-sm">
                            <h2 class="t-title-3 crop-health-heading"><x-ui.icon name="leaf" size="20" /> {{ __('What you can do now') }}</h2>
                            <ul class="crop-health-list">
                                <li>{{ __('Take a new photo in daylight, close to the sick part, so that the leaf, stem or fruit fills most of the picture.') }}</li>
                                <li>{{ __('Make a new check with the new photo.') }}</li>
                                <li>{{ __('If the problem spreads quickly or many plants are affected, contact your local Upazila Agriculture Office.') }}</li>
                            </ul>
                        </x-ui.card>
                    @else
                    @if ($items = $record->guidanceList('observed_symptoms'))
                        <x-ui.card class="stack stack-sm">
                            <h2 class="t-title-3 crop-health-heading"><x-ui.icon name="eye" size="20" /> {{ __('What can be seen') }}</h2>
                            <ul class="crop-health-list crop-health-text">
                                @foreach ($items as $item)<li>{{ $item }}</li>@endforeach
                            </ul>
                        </x-ui.card>
                    @endif

                    @if ($problems !== [])
                        <x-ui.card class="stack">
                            <h2 class="t-title-3 crop-health-heading"><x-ui.icon name="bug" size="20" /> {{ __('Possible problems') }}</h2>
                            <p class="t-callout t-muted">{{ __('These are possibilities to check, most likely first. None of them is confirmed.') }}</p>
                            <ol class="crop-health-problems">
                                @foreach ($problems as $problem)
                                    <li class="stack stack-sm crop-health-text">
                                        <p class="cluster">
                                            <strong>{{ $problem['name'] }}</strong>
                                            <x-ui.badge>{{ \App\Models\CropHealthRecord::problemKindLabel($problem['kind']) }}</x-ui.badge>
                                        </p>
                                        <p><span class="t-muted">{{ __('Signs that fit') }}:</span> {{ $problem['matching_signs'] }}</p>
                                        <p><span class="t-muted">{{ __('How to check') }}:</span> {{ $problem['how_to_check'] }}</p>
                                    </li>
                                @endforeach
                            </ol>
                        </x-ui.card>
                    @endif

                    @foreach ($sections as [$key, $heading, $icon])
                        @if ($items = $record->guidanceList($key))
                            <x-ui.card class="stack stack-sm">
                                <h2 class="t-title-3 crop-health-heading"><x-ui.icon :name="$icon" size="20" /> {{ $heading }}</h2>
                                <ul class="crop-health-list crop-health-text">
                                    @foreach ($items as $item)<li>{{ $item }}</li>@endforeach
                                </ul>
                            </x-ui.card>
                        @endif
                    @endforeach
                    @endif

                    <x-ui.card class="stack stack-sm">
                        <h2 class="t-title-3 crop-health-heading"><x-ui.icon name="heart-pulse" size="20" /> {{ __('Keep a treatment record') }}</h2>
                        <p class="t-callout t-muted">{{ __('When you treat this crop, save what you did and when, with a follow-up reminder. Your crop and description are filled in for you; you write the treatment yourself.') }}</p>
                        <form method="POST" action="{{ route('guidance.crop-health.treatment', $record) }}">
                            @csrf
                            <x-ui.button type="submit" size="md" variant="secondary" icon="plus">{{ __('Start a treatment record') }}</x-ui.button>
                        </form>
                    </x-ui.card>
                @elseif ($record->isInProgress())
                    <x-ui.alert tone="info" role="status" :title="__('Preparing your guidance')">
                        {{ __('This can take up to half a minute. This page will check again by itself.') }}
                        <div class="mt-2">
                            <x-ui.button size="md" variant="secondary" :href="route('guidance.crop-health.show', $record)">{{ __('Check now') }}</x-ui.button>
                        </div>
                    </x-ui.alert>
                @else
                    @if ($record->status === \App\Models\CropHealthRecord::STATUS_PENDING)
                        <x-ui.alert tone="info" :title="__('Guidance has not been generated yet')">
                            {{ __('Your answers and photo have been saved.') }}
                        </x-ui.alert>
                    @else
                        <x-ui.alert tone="danger" :title="__('Guidance could not be generated')">{{ $record->failureMessage() }}</x-ui.alert>
                    @endif

                    @if ($record->canRetry())
                        <form method="POST" action="{{ route('guidance.crop-health.retry', $record) }}" class="cluster">
                            @csrf
                            <x-ui.button type="submit" icon="bug">{{ __('Try again') }}</x-ui.button>
                            <span class="t-callout t-muted">{{ trans_choice(':count try left for this request.|:count tries left for this request.', $record->attemptsLeft(), ['count' => $record->attemptsLeft()]) }}</span>
                        </form>
                    @else
                        <p class="t-callout t-muted">{{ __('No more tries are left for this request. You can make a new request.') }}</p>
                    @endif
                @endif
            </div>

            <x-ui.card class="stack">
                <h2 class="t-title-3">{{ __('What you told us') }}</h2>
                <dl class="crop-health-facts">
                    <div><dt>{{ __('Crop') }}</dt><dd class="crop-health-text">{{ $record->crop_name }}</dd></div>
                    <div><dt>{{ __('Crop stage') }}</dt><dd>{{ $record->cropStageLabel() }}</dd></div>
                    <div><dt>{{ __('Which part looks sick?') }}</dt><dd>{{ $record->affectedPartLabel() }}</dd></div>
                    <div><dt>{{ __('How much of the field is affected?') }}</dt><dd>{{ $record->spreadLabel() }}</dd></div>
                    <div><dt>{{ __('Describe what you see') }}</dt><dd class="crop-health-text crop-health-text--lines">{{ $record->description }}</dd></div>
                </dl>
                <figure class="crop-health-photo">
                    <x-ui.large-photo :src="$record->photoUrl()" :alt="__('The crop photo you added')" loading="lazy" />
                    <figcaption class="t-caption t-muted">{{ __('Your photo. Only you can see it.') }}</figcaption>
                </figure>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
