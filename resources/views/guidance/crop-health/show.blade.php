{{--
    One crop health check (route guidance.crop-health.show, owner only). F16. Controller: CropHealthController@show.
    For now it shows only the status and what the farmer entered. The AI guidance is shown once it is built and
    checked (F16 T4/T5). The private photo path is never printed.
--}}
<x-layouts.app :title="__('Crop health check for :crop', ['crop' => $record->crop_name])">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/crop-health.css').'?v='.@filemtime(public_path('css/crop-health.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Crop health check for :crop', ['crop' => $record->crop_name])" class="crop-health-text">
            <x-slot:breadcrumbs>
                <a href="{{ route('health.index') }}">{{ __('Crop and animal health') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('guidance.crop-health.index') }}">{{ __('My crop health checks') }}</a>
            </x-slot:breadcrumbs>
        </x-ui.page-header>

        <p class="cluster mb-6">
            <x-ui.badge :tone="$record->statusTone()">{{ $record->statusLabel() }}</x-ui.badge>
            <span class="t-callout t-muted">
                <time datetime="{{ $record->created_at->toIso8601String() }}">{{ __('Requested :date', ['date' => $record->requestedAtForDisplay()]) }}</time>
            </span>
        </p>

        <div class="crop-health-layout">
            <div class="stack">
                @if ($record->status === \App\Models\CropHealthRecord::STATUS_PENDING)
                    <x-ui.alert tone="info" role="status" :title="__('Your check has been saved')">
                        {{ __('AI guidance is not available yet, so no guidance has been made for this check. Your answers and photo are kept privately.') }}
                    </x-ui.alert>
                @endif
                <x-ui.alert tone="info">
                    {{ __('Guidance from this check is preliminary. It is not a confirmed diagnosis. For a serious problem, contact your local agriculture officer.') }}
                </x-ui.alert>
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
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
