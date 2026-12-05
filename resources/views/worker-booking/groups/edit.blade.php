{{-- Rename a worker group (route worker.groups.edit, leader only). F21. Applications already sent keep the old name. --}}
<x-layouts.app :title="__('Rename group')" narrow>
    <x-ui.page-header :title="__('Rename group')" :subtitle="__('Applications already sent keep the name the farmer saw.')">
        <x-slot:breadcrumbs><a href="{{ route('worker.groups.show', $group) }}">{{ $group->name }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    <form method="POST" action="{{ route('worker.groups.update', $group) }}" class="stack">
        @csrf
        @method('PUT')
        @include('worker-booking.groups._form')
        <div><x-ui.button type="submit" icon="check">{{ __('Save') }}</x-ui.button></div>
    </form>
</x-layouts.app>
