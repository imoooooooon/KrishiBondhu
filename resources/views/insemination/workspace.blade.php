<x-layouts.app :title="__('f7.shared_cattle')">
    <div class="container stack">
        <x-ui.page-header :title="__('f7.shared_cattle')" :subtitle="__('f7.workspace_help')">
            <x-slot:breadcrumbs><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></x-slot:breadcrumbs>
        </x-ui.page-header>
        @forelse ($shares as $share)
            <x-ui.card class="stack stack-sm">
                <h2 class="t-title-3">{{ $share->cattle->title() }}</h2>
                <p class="t-caption t-muted">{{ $share->cattle->displayId() }}</p>
                @if ($share->cattle->isArchived())<x-ui.badge tone="info">{{ __('Archived') }}</x-ui.badge>@endif
                <div><x-ui.button variant="secondary" size="md" :href="route('cattle.inseminations.index', $share->cattle)">{{ __('f7.history') }}</x-ui.button></div>
            </x-ui.card>
        @empty
            <x-ui.empty-state icon="cow-head" :title="__('f7.no_shared_cattle')" />
        @endforelse
        {{ $shares->links('partials.pagination') }}
    </div>
</x-layouts.app>
