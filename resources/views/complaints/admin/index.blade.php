{{--
    Complaints to review (route admin.complaints.index). F22, administrators only. Controller: Admin\ComplaintController@index.
    Tabs (?status=): open (submitted or under review, the default), submitted, under_review, resolved, all.
    Complaints about a job this administrator takes part in, or written by them, are left out: another administrator handles them.
--}}
@php
    $tabs = [
        'open' => __('Needs action'),
        \App\Models\Complaint::STATUS_SUBMITTED => __('Submitted'),
        \App\Models\Complaint::STATUS_UNDER_REVIEW => __('Under review'),
        \App\Models\Complaint::STATUS_RESOLVED => __('Resolved'),
        'all' => __('All'),
    ];
@endphp
<x-layouts.app :title="__('Complaints to review')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Complaints to review')" :subtitle="__('Complaints from farmers and workers about farm jobs and bookings. Your answers are shown to the person who complained.')">
            <x-slot:breadcrumbs><a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a></x-slot:breadcrumbs>
        </x-ui.page-header>

        <nav class="cluster mb-6" aria-label="{{ __('Complaint status') }}">
            @foreach ($tabs as $key => $label)
                <x-ui.chip :href="route('admin.complaints.index', ['status' => $key])" :selected="$filter === $key">{{ $label }}</x-ui.chip>
            @endforeach
        </nav>

        <p class="t-callout t-muted mb-6">{{ __('Complaints you wrote, or about a job you posted, applied for or worked on, are not listed here. Another administrator handles them.') }}</p>

        @if ($complaints->isEmpty())
            <x-ui.empty-state icon="circle-check" :title="__('No complaints here')" :description="__('There are no complaints with this status for you to handle.')" />
        @else
            <div class="list-group">
                @foreach ($complaints as $complaint)
                    <x-ui.list-row icon="message-square-warning" :href="route('admin.complaints.show', $complaint)"
                        :title="$complaint->subject"
                        :subtitle="$complaint->reference().' · '.$complaint->complainant->name.' ('.$complaint->roleLabel().') · '.$complaint->contextLabel().' · '.$complaint->created_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j M Y')">
                        @include('complaints._status')
                    </x-ui.list-row>
                @endforeach
            </div>

            {{ $complaints->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
