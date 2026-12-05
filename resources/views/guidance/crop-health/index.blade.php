{{--
    "My crop health checks" (route guidance.crop-health.index, Farmer role). F16. Controller: CropHealthController@index.
    Only the signed-in farmer's own assessments, newest first, 10 per page.
--}}
<x-layouts.app :title="__('My crop health checks')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/crop-health.css').'?v='.@filemtime(public_path('css/crop-health.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('My crop health checks')" :subtitle="__('Your earlier crop disease checks and their status. Only you can see them.')">
            <x-slot:breadcrumbs><a href="{{ route('health.index') }}">{{ __('Crop and animal health') }}</a></x-slot:breadcrumbs>
            <x-slot:actions><x-ui.button size="md" icon="plus" :href="route('guidance.crop-health.create')">{{ __('New check') }}</x-ui.button></x-slot:actions>
        </x-ui.page-header>

        @if ($records->isEmpty())
            <x-ui.empty-state icon="bug" :title="__('You have not checked a crop problem yet')"
                :description="__('Add a photo of the sick crop and describe the problem to get preliminary guidance.')">
                <x-ui.button size="md" icon="plus" :href="route('guidance.crop-health.create')">{{ __('Check a crop problem') }}</x-ui.button>
            </x-ui.empty-state>
        @else
            <ul class="crop-health-records">
                @foreach ($records as $record)
                    <li>
                        <x-ui.card class="crop-health-record">
                            <div class="stack stack-sm">
                                <h2 class="t-title-3 crop-health-text">{{ $record->crop_name }}</h2>
                                <p class="cluster">
                                    <x-ui.badge :tone="$record->statusTone()">{{ $record->statusLabel() }}</x-ui.badge>
                                    <span class="t-callout t-muted"><time datetime="{{ $record->created_at->toIso8601String() }}">{{ $record->requestedAtForDisplay() }}</time></span>
                                </p>
                            </div>
                            <x-ui.button size="md" variant="secondary" icon-after="chevron-right" :href="route('guidance.crop-health.show', $record)">
                                {{ __('View result') }}<span class="visually-hidden"> {{ $record->crop_name }}, {{ $record->requestedAtForDisplay() }}</span>
                            </x-ui.button>
                        </x-ui.card>
                    </li>
                @endforeach
            </ul>

            {{ $records->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
