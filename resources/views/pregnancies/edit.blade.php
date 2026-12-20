{{-- F10: update the existing record using the same fields and version guard. --}}
<x-layouts.app :title="__('Edit pregnancy')" narrow>
    <x-ui.page-header :title="__('Edit pregnancy')" :subtitle="$cattle->title()">
        <x-slot:breadcrumbs>
            <a href="{{ route('cattle.pregnancies.index', $cattle) }}">{{ __('Pregnancy records') }}</a>
        </x-slot:breadcrumbs>
    </x-ui.page-header>
    <form method="POST" action="{{ route('pregnancies.update', $record) }}" class="stack stack-lg">
        @csrf
        @method('PATCH')
        <input type="hidden" name="version" value="{{ old('version', $record->version) }}">
        @include('pregnancies._form')
        <div class="cluster">
            <x-ui.button type="submit" icon="check">{{ __('Save changes') }}</x-ui.button>
            <x-ui.button variant="tertiary" :href="route('pregnancies.show', $record)">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
