{{--
    One of my complaints (route complaints.show). F22. Controller: ComplaintController@show.
    The complaint as sent, its status and every administrator answer. Read-only: the complainant cannot change a
    status or an answer. Links to the job or booking appear only while the person can still open those pages.
--}}
<x-layouts.app :title="$complaint->subject" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <x-ui.page-header :title="$complaint->subject" :eyebrow="$complaint->reference()" class="job-text">
        <x-slot:breadcrumbs><a href="{{ route('complaints.index') }}">{{ __('My complaints') }}</a></x-slot:breadcrumbs>
        <x-slot:actions>@include('complaints._status')</x-slot:actions>
    </x-ui.page-header>

    <div class="stack stack-lg">
        <x-ui.card>
            <dl class="job-facts">
                <div><dt>{{ __('Job') }}</dt><dd class="job-text">
                    @if ($jobUrl)<a href="{{ $jobUrl }}">{{ $complaint->job->title }}</a>@else{{ $complaint->job->title }}@endif
                </dd></div>
                @if ($complaint->booking)
                    <div><dt>{{ __('Booking') }}</dt><dd>
                        @if ($bookingUrl)<a href="{{ $bookingUrl }}">{{ $complaint->booking->reference() }}</a>@else{{ $complaint->booking->reference() }}@endif
                    </dd></div>
                @endif
                <div><dt>{{ __('Work date') }}</dt><dd>{{ ($complaint->booking?->work_date ?? $complaint->job->work_date)->translatedFormat('j F Y') }}</dd></div>
                <div><dt>{{ __('Sent on') }}</dt><dd>{{ $complaint->created_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j F Y, g:i a') }}</dd></div>
            </dl>
        </x-ui.card>

        <x-ui.card class="stack">
            <x-slot:title>{{ __('What you reported') }}</x-slot:title>
            <p class="job-text job-text--lines">{{ $complaint->description }}</p>
        </x-ui.card>

        <x-ui.card class="stack">
            <x-slot:title>{{ __('Progress and answers') }}</x-slot:title>
            @include('complaints._history')
            @if (! $complaint->isResolved())
                <p class="t-callout t-muted">{{ __('An administrator’s answer will appear here. Come back to this page to check.') }}</p>
            @endif
        </x-ui.card>

        <x-ui.card class="stack">
            <x-slot:title>{{ __('What the statuses mean') }}</x-slot:title>
            @include('complaints._meaning')
        </x-ui.card>
    </div>
</x-layouts.app>
