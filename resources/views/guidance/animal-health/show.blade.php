{{--
    One animal health check (route guidance.animal-health.show, owner only). F17. Controller: AnimalHealthController@show.
    For now it shows only the status and what the farmer entered. The urgency and the AI guidance are shown once the
    reviewed urgency rules and the AI call exist (F17 T4/T5). The private photo path is never printed.
--}}
<x-layouts.app :title="__('Animal health check: :name', ['name' => $record->displayName()])">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/animal-health.css').'?v='.@filemtime(public_path('css/animal-health.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Animal health check: :name', ['name' => $record->displayName()])" class="animal-health-text">
            <x-slot:breadcrumbs>
                <a href="{{ route('health.index') }}">{{ __('Crop and animal health') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('guidance.animal-health.index') }}">{{ __('My animal health checks') }}</a>
            </x-slot:breadcrumbs>
        </x-ui.page-header>

        <p class="cluster mb-6">
            <x-ui.badge :tone="$record->statusTone()">{{ $record->statusLabel() }}</x-ui.badge>
            <span class="t-callout t-muted">
                <time datetime="{{ $record->created_at->toIso8601String() }}">{{ __('Requested :date', ['date' => $record->requestedAtForDisplay()]) }}</time>
            </span>
        </p>

        <div class="animal-health-layout">
            <div class="stack">
                <x-ui.alert tone="warning" :title="__('Is your animal seriously ill?')">
                    {{ __('Do not wait for this guidance. Contact a veterinarian now.') }}
                    <div class="mt-2"><x-ui.button size="md" variant="secondary" icon="stethoscope" :href="route('vets.index')">{{ __('Find a veterinarian') }}</x-ui.button></div>
                </x-ui.alert>
                <x-ui.alert tone="info">
                    {{ __('Guidance from this check is preliminary. It is not a confirmed diagnosis and does not replace a veterinarian.') }}
                </x-ui.alert>
            </div>

            <x-ui.card class="stack">
                <h2 class="t-title-3">{{ __('What you told us') }}</h2>
                <dl class="animal-health-facts">
                    <div><dt>{{ __('Animal') }}</dt><dd>{{ $record->speciesLabel() }}</dd></div>
                    @if ($record->animal_label !== null)
                        <div><dt>{{ __('Name or tag') }}</dt><dd class="animal-health-text">{{ $record->animal_label }}</dd></div>
                    @endif
                    <div><dt>{{ __('Age') }}</dt><dd>{{ $record->ageGroupLabel() }}</dd></div>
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
