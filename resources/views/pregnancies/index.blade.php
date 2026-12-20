{{-- F10: owner-only pregnancy history. --}}
<x-layouts.app :title="__('Pregnancy records')">
    <div class="container stack stack-lg">
        <x-ui.page-header :title="__('Pregnancy records')" :subtitle="$cattle->title()">
            <x-slot:breadcrumbs>
                <a href="{{ route('cattle.show', $cattle) }}">{{ $cattle->title() }}</a>
            </x-slot:breadcrumbs>
            <x-slot:actions>
                @if ($canCreate)
                    <x-ui.button :href="route('cattle.pregnancies.create', $cattle)" icon="plus">{{ __('Register pregnancy') }}</x-ui.button>
                @endif
                <x-ui.button variant="secondary" :href="route('reminders.index')" icon="bell">{{ __('Follow-up Reminders') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>
        @if ($records->isEmpty())
            <x-ui.empty-state icon="calendar" :title="__('No pregnancy records')" :description="__('No pregnancy records have been added for this animal.')" />
        @else
            <div class="stack">
                @foreach ($records as $record)
                    <x-ui.card class="stack">
                        <div class="cluster cluster--between">
                            <h2 class="t-title-3">{{ $record->checked_on->translatedFormat('j M Y') }}</h2>
                            <x-ui.badge :tone="$record->isConfirmed() ? 'success' : ($record->isActive() ? 'warning' : 'info')">{{ $statusLabels[$record->status] }}</x-ui.badge>
                        </div>
                        <dl class="stack stack-sm">
                            <div class="cluster cluster--between"><dt>{{ __('Expected calving date') }}</dt><dd>{{ $record->expected_calving_on?->translatedFormat('j M Y') ?? __('Not recorded') }}</dd></div>
                            <div class="cluster cluster--between"><dt>{{ __('Actual calving date') }}</dt><dd>{{ $record->actual_calving_on?->translatedFormat('j M Y') ?? __('Not recorded') }}</dd></div>
                        </dl>
                        <div><x-ui.button variant="secondary" :href="route('pregnancies.show', $record)">{{ __('Pregnancy details') }}</x-ui.button></div>
                    </x-ui.card>
                @endforeach
            </div>
            {{ $records->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
