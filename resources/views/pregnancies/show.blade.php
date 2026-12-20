{{-- F10: pregnancy details, with the existing validated calving action. --}}
<x-layouts.app :title="__('Pregnancy details')" narrow>
    <div class="stack stack-lg">
        <x-ui.page-header :title="__('Pregnancy details')" :subtitle="$cattle->title()">
            <x-slot:breadcrumbs>
                <a href="{{ route('cattle.pregnancies.index', $cattle) }}">{{ __('Pregnancy records') }}</a>
            </x-slot:breadcrumbs>
            <x-slot:actions>
                @if ($canEdit)
                    <x-ui.button variant="secondary" icon="pencil" :href="route('pregnancies.edit', $record)">{{ __('Edit pregnancy') }}</x-ui.button>
                @endif
            </x-slot:actions>
        </x-ui.page-header>
        @if (session('status'))
            <x-ui.alert tone="success" role="status">{{ session('status') }}</x-ui.alert>
        @endif
        <x-ui.card class="stack">
            <div class="cluster cluster--between">
                <h2 class="t-title-3">{{ __('Pregnancy status') }}</h2>
                <x-ui.badge :tone="$record->isConfirmed() ? 'success' : ($record->isActive() ? 'warning' : 'info')">{{ $statusLabels[$record->status] }}</x-ui.badge>
            </div>
            <dl class="stack stack-sm">
                <div class="cluster cluster--between"><dt>{{ __('Check date') }}</dt><dd>{{ $record->checked_on->translatedFormat('j M Y') }}</dd></div>
                <div class="cluster cluster--between"><dt>{{ __('Expected calving date') }}</dt><dd>{{ $record->expected_calving_on?->translatedFormat('j M Y') ?? __('Not recorded') }}</dd></div>
                <div class="cluster cluster--between"><dt>{{ __('Next checkup date') }}</dt><dd>{{ $record->next_check_on?->translatedFormat('j M Y') ?? __('Not recorded') }}</dd></div>
                <div class="cluster cluster--between"><dt>{{ __('Actual calving date') }}</dt><dd>{{ $record->actual_calving_on?->translatedFormat('j M Y') ?? __('Not recorded') }}</dd></div>
                <div class="cluster cluster--between"><dt>{{ __('Insemination records') }}</dt><dd>
                    @if ($record->inseminationRecord)
                        <a href="{{ route('inseminations.show', $record->inseminationRecord) }}">{{ $record->inseminationRecord->service_date->translatedFormat('j M Y') }}</a>
                    @else
                        {{ __('Not linked') }}
                    @endif
                </dd></div>
                <div class="stack stack-sm"><dt>{{ __('Notes') }}</dt><dd>{{ $record->notes ?: __('Not recorded') }}</dd></div>
            </dl>
            <div><x-ui.button variant="tertiary" :href="route('reminders.index')" icon="bell">{{ __('Follow-up Reminders') }}</x-ui.button></div>
        </x-ui.card>
        @if ($canCalve)
            <x-ui.card class="stack">
                <h2 class="t-title-3">{{ __('Record calving') }}</h2>
                <form method="POST" action="{{ route('pregnancies.calving', $record) }}" class="stack">
                    @csrf
                    <input type="hidden" name="version" value="{{ old('version', $record->version) }}">
                    @error('version')<x-ui.alert tone="danger" role="alert">{{ $message }}</x-ui.alert>@enderror
                    <x-ui.field name="actual_calving_on" type="date" :label="__('Actual calving date')" :value="$today" :min="$record->checked_on->toDateString()" :max="$today" required />
                    <div><x-ui.button type="submit" icon="check">{{ __('Record calving') }}</x-ui.button></div>
                </form>
            </x-ui.card>
        @endif
    </div>
</x-layouts.app>
