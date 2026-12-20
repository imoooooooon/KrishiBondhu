<x-layouts.app :title="__('f7.record_service')" narrow>
    <div class="stack">
        <x-ui.page-header :title="__('f7.record_service')" :subtitle="$cattle->title().' · '.$cattle->displayId()">
            <x-slot:breadcrumbs>
                <a href="{{ route('agent.cattle.index') }}">{{ __('f7.shared_cattle') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('cattle.inseminations.index', $cattle) }}">{{ __('f7.history') }}</a>
            </x-slot:breadcrumbs>
        </x-ui.page-header>
        @if ($errors->any())
            <x-ui.alert tone="danger" role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </x-ui.alert>
        @endif
        @if ($message)
            <x-ui.alert tone="warning" role="alert">{{ $message }}</x-ui.alert>
        @endif
        <form class="card stack" method="POST" action="{{ route('cattle.inseminations.store', $cattle) }}">
            @csrf
            <input type="hidden" name="submission_token" value="{{ old('submission_token', $draft['submission_token']) }}">
            <x-ui.field name="service_date" type="date" :label="__('f7.service_date')" :value="$draft['service_date'] ?? null" :max="now('Asia/Dhaka')->toDateString()" required />
            <x-ui.field name="sire_reference" :label="__('f7.sire')" :value="$draft['sire_reference'] ?? null" maxlength="120" :hint="__('f7.external_help')" required />
            <x-ui.field name="cost" type="number" :label="__('f7.cost')" :value="$draft['cost'] ?? null" min="0" max="9999999999.99" step="0.01" prefix="৳" required />
            <x-ui.textarea name="notes" :label="__('f7.notes')" :value="$draft['notes'] ?? null" maxlength="2000" />
            @if ($review)
                <input type="hidden" name="review_token" value="{{ $review['token'] }}">
                <x-ui.alert :tone="$review['summary']['tone']" :title="$review['summary']['headline']">
                    <p>{{ __('f7.reviewed_sire') }}: {{ $draft['sire_reference'] }}</p>
                    @foreach ($review['summary']['relationship'] as $line)<p>{{ $line }}</p>@endforeach
                    @foreach ($review['summary']['missing'] as $line)<p>{{ $line }}</p>@endforeach
                    <p>{{ $review['summary']['note'] }}</p>
                </x-ui.alert>
                <label class="check">
                    <input type="checkbox" name="acknowledged" value="1">
                    <span>{{ __('f7.acknowledge') }}</span>
                </label>
                <p class="t-caption t-muted">{{ __('f7.review_again') }}</p>
            @endif
            <div class="cluster">
                <x-ui.button type="submit" name="intent" value="review" :variant="$review ? 'secondary' : 'primary'" icon="shield-check">{{ __('f7.check') }}</x-ui.button>
                @if ($review)
                    <x-ui.button type="submit" name="intent" value="save">{{ __('f7.save') }}</x-ui.button>
                @endif
                <x-ui.button variant="tertiary" :href="route('cattle.inseminations.index', $cattle)">{{ __('Cancel') }}</x-ui.button>
            </div>
        </form>
    </div>
</x-layouts.app>
