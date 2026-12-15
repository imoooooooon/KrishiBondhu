{{--
    Report a problem (route complaints.create?job=ID or ?booking=ID). F22. Controller: ComplaintController@create.
    Reached from the job page (its farmer), an application page (farmer, applicant, workers on the roster) or a
    booking page. The job or booking is sent as a hidden field and checked again by StoreComplaintRequest.
--}}
<x-layouts.app :title="__('Report a problem')" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <x-ui.page-header :title="__('Report a problem')" :subtitle="$booking ? __('About booking :ref', ['ref' => $booking->reference()]) : __('About this job')">
        <x-slot:breadcrumbs><a href="{{ route('complaints.index') }}">{{ __('My complaints') }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    <div class="stack stack-lg">
        <x-ui.card>
            <x-slot:title>{{ $job->title }}</x-slot:title>
            <dl class="job-facts">
                <div><dt>{{ __('Work date') }}</dt><dd>{{ ($booking?->work_date ?? $job->work_date)->translatedFormat('l, j F Y') }}</dd></div>
                <div><dt>{{ __('Location') }}</dt><dd>{{ $job->location }}</dd></div>
                @if ($booking)
                    <div><dt>{{ __('Booking') }}</dt><dd>{{ $booking->reference() }}</dd></div>
                    <div><dt>{{ $booking->group_name ? __('Group leader') : __('Worker') }}</dt><dd>{{ $booking->applicant->name }}</dd></div>
                @endif
            </dl>
        </x-ui.card>

        <x-ui.alert tone="info" :title="__('What happens when you send it')">
            <ul class="booking-errors">
                <li>{{ __('Only you and Krishi Bondhu administrators can read your complaint. The farmer, the group leader and other workers are not shown it.') }}</li>
                <li>{{ __('An administrator reviews it and writes an answer, which you will see on the complaint page under “My complaints”.') }}</li>
                <li>{{ __('Sending a complaint does not change the booking, the wage or anything else by itself.') }}</li>
                <li>{{ __('You cannot edit it after sending. If something new happens, send another complaint.') }}</li>
            </ul>
        </x-ui.alert>

        @include('worker-booking._errors', ['title' => __('The complaint was not sent.')])

        <x-ui.card>
            <form method="POST" action="{{ route('complaints.store') }}" class="stack" novalidate>
                @csrf
                <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                @if ($booking)
                    <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                @else
                    <input type="hidden" name="job_id" value="{{ $job->id }}">
                @endif

                <x-ui.field name="subject" :label="__('Subject')" maxlength="{{ \App\Models\Complaint::SUBJECT_MAX }}" required
                    :hint="__('A short summary, for example “Wage not paid in full”. Up to :max characters.', ['max' => \App\Models\Complaint::SUBJECT_MAX])" />
                <x-ui.textarea name="description" :label="__('What happened?')" rows="8" maxlength="{{ \App\Models\Complaint::TEXT_MAX }}" required
                    :hint="__('Say what happened, when, and who was involved. Up to :max characters.', ['max' => \App\Models\Complaint::TEXT_MAX])" />

                <div class="cluster">
                    <x-ui.button type="submit" size="md" icon="flag">{{ __('Send complaint') }}</x-ui.button>
                    <x-ui.button size="md" variant="tertiary" :href="route('complaints.index')">{{ __('Cancel') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layouts.app>
