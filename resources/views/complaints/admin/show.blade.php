{{--
    Review one complaint (route admin.complaints.show). F22, administrators without a conflict of interest.
    Controller: Admin\ComplaintController@show; the form posts to @update (PATCH).
    Shows only what is needed to handle it: the complainant, the job and booking it is about, the report and history.
    The hidden "version" is the complaint's version NOW: if another administrator saves first, this form is refused
    (nothing is overwritten) and the page shows their update, with this administrator's typed answer kept.
--}}
@php
    $choices = [];
    foreach ($complaint->nextStatuses() as $next) {
        $choices[$next] = match (true) {
            $next === \App\Models\Complaint::STATUS_RESOLVED => __('Resolved: handling is finished (an explanation is required)'),
            $next === $complaint->status => __('Keep under review and add a response'),
            default => __('Under review: you are looking into it'),
        };
    }
    $chosen = old('status', array_key_first($choices));
@endphp
<x-layouts.app :title="$complaint->reference()" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <x-ui.page-header :title="$complaint->subject" :eyebrow="$complaint->reference()" class="job-text">
        <x-slot:breadcrumbs><a href="{{ route('admin.complaints.index') }}">{{ __('Complaints to review') }}</a></x-slot:breadcrumbs>
        <x-slot:actions>@include('complaints._status')</x-slot:actions>
    </x-ui.page-header>

    <div class="stack stack-lg">
        <x-ui.card>
            <x-slot:title>{{ __('Who complained') }}</x-slot:title>
            <dl class="job-facts">
                <div><dt>{{ __('Name') }}</dt><dd>{{ $complaint->complainant->name }}</dd></div>
                <div><dt>{{ __('Mobile number') }}</dt><dd class="t-num">{{ $complaint->complainant->phone }}</dd></div>
                <div><dt>{{ __('Took part as') }}</dt><dd>{{ $complaint->roleLabel() }}</dd></div>
                <div><dt>{{ __('Sent on') }}</dt><dd>{{ $complaint->created_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j F Y, g:i a') }}</dd></div>
            </dl>
        </x-ui.card>

        <x-ui.card>
            <x-slot:title>{{ $complaint->booking ? __('Booking :ref', ['ref' => $complaint->booking->reference()]) : __('Job') }}</x-slot:title>
            <dl class="job-facts">
                <div><dt>{{ __('Job') }}</dt><dd class="job-text">{{ $complaint->job->title }}</dd></div>
                <div><dt>{{ __('Farmer') }}</dt><dd>{{ $complaint->job->farmer->name }}</dd></div>
                <div><dt>{{ __('Location') }}</dt><dd>{{ $complaint->job->location }}</dd></div>
                <div><dt>{{ __('Work date') }}</dt><dd>{{ ($complaint->booking?->work_date ?? $complaint->job->work_date)->translatedFormat('j F Y') }}</dd></div>
                <div><dt>{{ __('Job status') }}</dt><dd>{{ $complaint->job->displayStatus() }}</dd></div>
                @if ($complaint->booking)
                    <div><dt>{{ $complaint->booking->group_name ? __('Group leader') : __('Worker') }}</dt><dd>{{ $complaint->booking->applicant->name }}</dd></div>
                    @if ($complaint->booking->group_name)
                        <div><dt>{{ __('Group') }}</dt><dd>{{ $complaint->booking->group_name }}</dd></div>
                    @endif
                    <div><dt>{{ __('Workers booked') }}</dt><dd class="t-num">{{ $complaint->booking->headcount }}</dd></div>
                    <div><dt>{{ __('Agreed wage') }}</dt><dd><x-ui.price :amount="$complaint->booking->wage_amount" :decimals="2" /> {{ $complaint->booking->termsLabel() }}</dd></div>
                @endif
            </dl>
        </x-ui.card>

        <x-ui.card class="stack">
            <x-slot:title>{{ __('The complaint') }}</x-slot:title>
            <p class="job-text job-text--lines">{{ $complaint->description }}</p>
        </x-ui.card>

        <x-ui.card class="stack">
            <x-slot:title>{{ __('History') }}</x-slot:title>
            @include('complaints._history', ['forAdmin' => true])
        </x-ui.card>

        @if ($complaint->isResolved())
            <x-ui.alert tone="success" :title="__('Resolved')">{{ __('This complaint is resolved. Its history is final and cannot be changed.') }}</x-ui.alert>
        @else
            <x-ui.card class="stack" id="respond">
                <x-slot:title>{{ __('Respond') }}</x-slot:title>
                @include('worker-booking._errors', ['title' => __('Nothing was saved.')])
                <form method="POST" action="{{ route('admin.complaints.update', $complaint) }}" class="stack" novalidate>
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="version" value="{{ $complaint->version }}">

                    <fieldset class="fieldset">
                        <legend class="field__label">{{ __('New status') }}</legend>
                        @foreach ($choices as $value => $label)
                            <x-ui.checkbox type="radio" name="status" :value="$value" :label="$label" :checked="$chosen === $value" />
                        @endforeach
                    </fieldset>

                    <x-ui.textarea name="response" :label="__('Response to the complainant')" rows="6" maxlength="{{ \App\Models\Complaint::TEXT_MAX }}"
                        :hint="__('The complainant reads this. Required to resolve: explain the outcome, also when the complaint was not upheld. Resolving does not change the booking or the wage.')" />

                    <div><x-ui.button type="submit" size="md" icon="check">{{ __('Save update') }}</x-ui.button></div>
                </form>
            </x-ui.card>
        @endif

        <x-ui.card class="stack">
            <x-slot:title>{{ __('What the statuses mean') }}</x-slot:title>
            @include('complaints._meaning')
        </x-ui.card>
    </div>
</x-layouts.app>
