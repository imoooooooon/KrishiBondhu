{{-- F7: the agent's own records for currently shared cattle. --}}
<x-layouts.app :title="__('f7.history')">
    <div class="container stack stack-lg">
        <x-ui.page-header :title="__('f7.history')" :subtitle="__('f7.workspace_help')">
            <x-slot:breadcrumbs>
                <a href="{{ route('agent.cattle.index') }}">{{ __('f7.shared_cattle') }}</a>
            </x-slot:breadcrumbs>
            <x-slot:actions>
                <x-ui.button variant="secondary" :href="route('agent.cattle.index')">{{ __('f7.shared_cattle') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>
        @forelse ($records as $record)
            <x-ui.card class="stack stack-sm">
                <div class="cluster cluster--between">
                    <h2 class="t-title-3">{{ $record->cattle->title() }}</h2>
                    @if ($record->cattle->isArchived())<x-ui.badge tone="info">{{ __('Archived') }}</x-ui.badge>@endif
                </div>
                <p class="t-caption t-muted">{{ $record->cattle->displayId() }} · {{ $record->service_date->translatedFormat('j M Y') }}</p>
                <p>{{ __('f7.sire') }}: {{ $record->sire_reference }}</p>
                <p>{{ __('f7.cost') }}: ৳{{ $record->cost }}</p>
                <p class="t-caption t-muted">{{ __('f7.version', ['version' => $record->version]) }}</p>
                <div class="cluster">
                    <x-ui.button variant="secondary" size="md" :href="route('inseminations.show', $record)">{{ __('f7.view_versions') }}</x-ui.button>
                    <x-ui.button variant="tertiary" size="md" :href="route('cattle.inseminations.index', $record->cattle)">{{ __('f7.history') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.empty-state icon="syringe" :title="__('f7.no_records')" />
        @endforelse
        {{ $records->links('partials.pagination') }}
    </div>
</x-layouts.app>
