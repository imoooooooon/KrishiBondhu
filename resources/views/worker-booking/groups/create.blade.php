{{-- Create a worker group (route worker.groups.create). F21. You become its leader. --}}
<x-layouts.app :title="__('Create a group')" narrow>
    <x-ui.page-header :title="__('Create a group')" :subtitle="__('You will be the group leader. Next, invite workers by their mobile number.')">
        <x-slot:breadcrumbs><a href="{{ route('worker.groups.index') }}">{{ __('My groups') }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    <form method="POST" action="{{ route('worker.groups.store') }}" class="stack">
        @csrf
        @include('worker-booking.groups._form', ['group' => null])
        <div><x-ui.button type="submit" icon="plus">{{ __('Create group') }}</x-ui.button></div>
    </form>
</x-layouts.app>
