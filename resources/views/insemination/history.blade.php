<x-layouts.app :title="__('f7.history')">
    <div class="container stack">
        <x-ui.page-header :title="__('f7.history')" :subtitle="$cattle->title().' · '.$cattle->displayId()">
            <x-slot:breadcrumbs>
                @if ($owner)
                    <a href="{{ route('cattle.show', $cattle) }}">{{ __('My cattle') }}</a>
                @else
                    <a href="{{ route('agent.cattle.index') }}">{{ __('f7.shared_cattle') }}</a>
                @endif
            </x-slot:breadcrumbs>
        </x-ui.page-header>
        @if ($errors->any())
            <x-ui.alert tone="danger" role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </x-ui.alert>
        @endif
        @if ($owner)
            <x-ui.card class="stack">
                <h2 class="t-title-3">{{ __('f7.permissions') }}</h2>
                <p class="t-callout t-muted">{{ __('f7.permission_help') }}</p>
                @if (! $cattle->isArchived() && $cattle->sex === 'female')
                    <form class="stack" method="POST" action="{{ route('cattle.agents.store', $cattle) }}">
                        @csrf
                        <x-ui.field name="agent_phone" type="tel" :label="__('f7.agent_phone')" maxlength="40" required />
                        <div><x-ui.button type="submit">{{ __('f7.grant') }}</x-ui.button></div>
                    </form>
                @else
                    <p>{{ __('f7.active_only') }}</p>
                @endif
                @forelse ($shares as $share)
                    <div class="cluster cluster--between">
                        <div><strong>{{ $share->agent->name }}</strong><p class="t-caption t-muted">{{ $share->agent->phone }}</p></div>
                        <form method="POST" action="{{ route('cattle.agents.destroy', [$cattle, $share->agent]) }}">
                            @csrf @method('DELETE')
                            <x-ui.button type="submit" variant="danger" size="md">{{ __('f7.revoke') }}</x-ui.button>
                        </form>
                    </div>
                @empty
                    <p class="t-muted">{{ __('f7.no_shares') }}</p>
                @endforelse
            </x-ui.card>
        @endif
        @if (! $owner && ! $cattle->isArchived() && $cattle->sex === 'female')
            <div><x-ui.button icon="plus" :href="route('cattle.inseminations.create', $cattle)">{{ __('f7.record_service') }}</x-ui.button></div>
        @endif
        @forelse ($records as $record)
            <x-ui.card class="stack stack-sm">
                <h2 class="t-title-3">{{ $record->service_date->translatedFormat('j M Y') }}</h2>
                <p>{{ __('f7.sire') }}: {{ $record->sire_reference }}</p>
                <p>{{ __('f7.cost') }}: ৳{{ $record->cost }}</p>
                <p>{{ __('f7.agent') }}: {{ $record->agent_name }}</p>
                @if ($record->notes)<p>{{ $record->notes }}</p>@endif
                <p class="t-caption t-muted">{{ __('f7.version', ['version' => $record->version]) }}</p>
                <div><x-ui.button size="md" variant="secondary" :href="route('inseminations.show', $record)">{{ __('f7.view_versions') }}</x-ui.button></div>
            </x-ui.card>
        @empty
            <x-ui.empty-state icon="syringe" :title="__('f7.no_records')" />
        @endforelse
        {{ $records->links('partials.pagination') }}
    </div>
</x-layouts.app>
