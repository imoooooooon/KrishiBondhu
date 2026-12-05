{{--
    "My animal health checks" (route guidance.animal-health.index, Farmer role). F17. Controller: AnimalHealthController@index.
    Only the signed-in farmer's own assessments, newest first, 10 per page.
--}}
<x-layouts.app :title="__('My animal health checks')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/animal-health.css').'?v='.@filemtime(public_path('css/animal-health.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('My animal health checks')" :subtitle="__('Your earlier checks of your cows and goats and their status. Only you can see them.')">
            <x-slot:breadcrumbs><a href="{{ route('health.index') }}">{{ __('Crop and animal health') }}</a></x-slot:breadcrumbs>
            <x-slot:actions><x-ui.button size="md" icon="plus" :href="route('guidance.animal-health.create')">{{ __('New animal check') }}</x-ui.button></x-slot:actions>
        </x-ui.page-header>

        @if ($records->isEmpty())
            <x-ui.empty-state icon="cow-head" :title="__('You have not checked an animal yet')"
                :description="__('Describe what you see in your cow or goat to get preliminary guidance and know when to call a veterinarian.')">
                <x-ui.button size="md" icon="plus" :href="route('guidance.animal-health.create')">{{ __('Check an animal') }}</x-ui.button>
            </x-ui.empty-state>
        @else
            <ul class="animal-health-records">
                @foreach ($records as $record)
                    <li>
                        <x-ui.card class="animal-health-record">
                            <div class="stack stack-sm">
                                <h2 class="t-title-3 animal-health-text">{{ $record->displayName() }}</h2>
                                <p class="cluster">
                                    <x-ui.badge>{{ $record->speciesLabel() }}</x-ui.badge>
                                    <x-ui.badge :tone="$record->statusTone()">{{ $record->statusLabel() }}</x-ui.badge>
                                    <span class="t-callout t-muted"><time datetime="{{ $record->created_at->toIso8601String() }}">{{ $record->requestedAtForDisplay() }}</time></span>
                                </p>
                            </div>
                            <x-ui.button size="md" variant="secondary" icon-after="chevron-right" :href="route('guidance.animal-health.show', $record)">
                                {{ __('View result') }}<span class="visually-hidden"> {{ $record->displayName() }}, {{ $record->requestedAtForDisplay() }}</span>
                            </x-ui.button>
                        </x-ui.card>
                    </li>
                @endforeach
            </ul>

            {{ $records->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
