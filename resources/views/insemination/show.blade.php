<x-layouts.app :title="__('f7.view_versions')" narrow>
    <div class="stack">
        <x-ui.page-header :title="__('f7.view_versions')" :subtitle="$cattle->title().' · '.$cattle->displayId()">
            <x-slot:breadcrumbs><a href="{{ route('cattle.inseminations.index', $cattle) }}">{{ __('f7.history') }}</a></x-slot:breadcrumbs>
        </x-ui.page-header>
        <x-ui.card class="stack">
            <h2 class="t-title-3">{{ __('f7.current_version') }} · {{ __('f7.version', ['version' => $record->version]) }}</h2>
            @include('insemination._version-values', ['values' => ['service_date' => $record->service_date->toDateString(), 'sire_reference' => $record->sire_reference, 'cost' => $record->cost, 'notes' => $record->notes, 'agent_name' => $record->agent_name, 'breeding_check' => $record->breeding_check]])
            @if ($canCorrect)
                <div><x-ui.button size="md" icon="pencil" :href="route('inseminations.edit', $record)">{{ __('f7.correct_service') }}</x-ui.button></div>
            @endif
        </x-ui.card>
        <h2 class="t-title-2">{{ __('f7.previous_versions') }}</h2>
        @forelse ($revisions as $revision)
            <x-ui.card class="stack stack-sm">
                <h3 class="t-title-3">{{ __('f7.version', ['version' => $revision->version]) }}</h3>
                @include('insemination._version-values', ['values' => $revision->snapshot])
                <p><strong>{{ __('f7.reason') }}:</strong> {{ $revision->reason }}</p>
                <p class="t-caption t-muted">{{ __('f7.corrected_at') }}: {{ $revision->created_at->timezone('Asia/Dhaka')->translatedFormat('j M Y, H:i') }}</p>
            </x-ui.card>
        @empty
            <p class="t-muted">{{ __('f7.no_revisions') }}</p>
        @endforelse
        {{ $revisions->links('partials.pagination') }}
    </div>
</x-layouts.app>
