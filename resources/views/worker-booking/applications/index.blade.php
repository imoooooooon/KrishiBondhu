{{--
    My applications (route worker.applications.index). F21. Controller: JobApplicationController@index.
    Applications this worker sent (alone or as a group leader), and group applications they are on.
--}}
<x-layouts.app :title="__('My applications')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('My applications')" :subtitle="__('Jobs you applied for, alone or with your group, and where each wage negotiation stands.')">
            <x-slot:breadcrumbs><a href="{{ route('jobs.index') }}">{{ __('Farm jobs') }}</a></x-slot:breadcrumbs>
            <x-slot:actions>
                <x-ui.button size="md" variant="secondary" icon="users" :href="route('worker.groups.index')">{{ __('My groups') }}</x-ui.button>
                <x-ui.button size="md" variant="secondary" icon="badge-check" :href="route('bookings.index')">{{ __('My bookings') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        @include('worker-booking._your-turn-filter', ['route' => 'worker.applications.index'])

        @if ($applications->isEmpty() && $yourTurn)
            <x-ui.empty-state icon="bell" :title="__('Nothing is waiting for your answer')" :description="__('When a farmer makes a counteroffer, it appears here.')" />
        @elseif ($applications->isEmpty())
            <x-ui.empty-state icon="briefcase" :title="__('You have not applied for a job yet')" :description="__('Find a job and apply from its details page.')">
                <x-ui.button size="md" icon="search" :href="route('jobs.index')">{{ __('Find jobs') }}</x-ui.button>
            </x-ui.empty-state>
        @else
            <div class="list-group">
                @foreach ($applications as $application)
                    @php $latest = $application->offers->last(); @endphp
                    <x-ui.list-row icon="briefcase" :href="route('worker.applications.show', $application)"
                        :title="$application->job->title"
                        :subtitle="$application->job->work_date->translatedFormat('j M Y').' · '.($application->isGroup() ? __('Group: :name', ['name' => $application->group_name]) : __('Alone')).($latest ? ' · ৳ '.$latest->amount.' '.$latest->termsLabel() : '')">
                        @include('worker-booking._status')
                    </x-ui.list-row>
                @endforeach
            </div>

            {{ $applications->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
