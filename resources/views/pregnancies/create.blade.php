{{-- F10 pregnancy registration. --}}
<x-layouts.app :title="__('Register pregnancy')" narrow>
    <x-ui.page-header :title="__('Register pregnancy')" :subtitle="$cattle->title()">
        <x-slot:breadcrumbs>
            <a href="{{ route('cattle.show', $cattle) }}">{{ $cattle->title() }}</a>
        </x-slot:breadcrumbs>
    </x-ui.page-header>

    <form method="POST" action="{{ route('cattle.pregnancies.store', $cattle) }}" class="stack stack-lg">
        @csrf
        @include('pregnancies._form', ['record' => null])
        <div class="cluster">
            <x-ui.button type="submit">{{ __('Save pregnancy record') }}</x-ui.button>
            <x-ui.button variant="tertiary" :href="route('cattle.pregnancies.index', $cattle)">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
