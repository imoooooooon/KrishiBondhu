{{--
    Applications for one of my jobs (route farmer.jobs.applications.index, job owner only). F21.
    Controller: JobApplicationController@farmerIndex. Agreed applications (ready to confirm) come first.
--}}
<x-layouts.app :title="__('Applications').' · '.$job->title">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Applications')" :subtitle="$job->title" class="job-text">
            <x-slot:breadcrumbs>
                <a href="{{ route('farmer.jobs.index') }}">{{ __('My posted jobs') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('farmer.jobs.show', $job) }}">{{ __('Job details') }}</a>
            </x-slot:breadcrumbs>
        </x-ui.page-header>

        <div class="grid booking-stats mb-8">
            <x-ui.card><x-ui.stat :label="__('Workers needed')" :value="$job->required_workers" /></x-ui.card>
            <x-ui.card><x-ui.stat :label="__('Workers booked')" :value="$booked" /></x-ui.card>
            <x-ui.card><x-ui.stat :label="__('Places left')" :value="max(0, $job->required_workers - $booked)" /></x-ui.card>
        </div>

        @if ($applications->isEmpty())
            <x-ui.empty-state icon="users" :title="__('No applications yet')" :description="__('Workers who apply for this job will appear here.')" />
        @else
            <div class="list-group">
                @foreach ($applications as $application)
                    @php $latest = $application->offers->last(); @endphp
                    <x-ui.list-row :icon="$application->isGroup() ? 'users' : 'user'" :href="route('farmer.jobs.applications.show', [$job, $application])"
                        :title="$application->isGroup() ? __('Group: :name', ['name' => $application->group_name]).' ('.$application->applicant->name.')' : $application->applicant->name"
                        :subtitle="trans_choice('{1} :count worker|[2,*] :count workers', $application->headcount, ['count' => $application->headcount]).($latest ? ' · ৳ '.$latest->amount.' '.$latest->termsLabel() : '')">
                        @include('worker-booking._status')
                    </x-ui.list-row>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts.app>
