{{--
    One job application and its wage negotiation (F21). Routes: worker.applications.show (applicant, group leader,
    workers on the roster) and farmer.jobs.applications.show (the job's farmer). Controller: JobApplicationController.

    $side: "farmer", "worker" (applicant / group leader) or null (a worker on a group's roster: read only).
    $pending: the offer waiting for an answer, or null. $remaining: places left on the job right now.
    $busyWorkers: roster workers already booked on another job that day (the booking cannot be confirmed).
    $guidance: the usual agreed wage for this kind of work, or null.
    Only the side that did NOT make the pending offer sees Accept and Counter. When the offer has expired nobody can
    accept it, and its author may send a new one too. Every answer form sends the id of the
    offer it answers, so an answer to an older offer (another tab, a slow phone) is refused by the server.
--}}
@use('App\Models\JobApplication')
@use('App\Models\WageOffer')
@php
    $isFarmer = $side === WageOffer::SIDE_FARMER;
    $updateUrl = $isFarmer ? route('farmer.jobs.applications.update', [$job, $application]) : route('worker.applications.update', $application);
    $expired = $pending?->isExpired() ?? false;
    $mine = $pending?->side === $side;
    $canAccept = $side !== null && $pending !== null && ! $mine && ! $expired;
    $canOffer = $side !== null && $pending !== null && (! $mine || $expired);
    $agreed = $application->acceptedOffer();
    $leaderWorks = $application->workers->contains('worker_id', $application->applicant_id);
    $jobOpen = $job->isAvailable();
@endphp
<x-layouts.app :title="$job->title.' · '.$application->reference()" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <x-ui.page-header :title="$job->title" :eyebrow="$application->reference()" class="job-text">
        <x-slot:breadcrumbs>
            @if ($isFarmer)
                <a href="{{ route('farmer.jobs.index') }}">{{ __('My posted jobs') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('farmer.jobs.applications.index', $job) }}">{{ __('Applications') }}</a>
            @else
                <a href="{{ route('worker.applications.index') }}">{{ __('My applications') }}</a>
            @endif
        </x-slot:breadcrumbs>
        <x-slot:actions>@include('worker-booking._status')</x-slot:actions>
    </x-ui.page-header>

    @include('worker-booking._errors', ['title' => __('Your answer was not saved.')])

    <div class="stack stack-lg">
        {{-- Where it stands and what happens next. --}}
        <x-ui.card class="stack">
            <h2 class="t-title-3">
                @switch($application->status)
                    @case(JobApplication::STATUS_NEGOTIATING)
                        {{ match (true) {
                            $canAccept => __('Your turn: answer the latest offer'),
                            $expired && $mine => __('Your offer was not answered in time. You can send a new one.'),
                            $expired => __('The latest offer has expired'),
                            default => __('Waiting for the other side to answer'),
                        } }}
                        @break
                    @case(JobApplication::STATUS_AGREED)
                        {{ $isFarmer ? __('The wage is agreed. Confirm the booking when you are ready.') : __('The wage is agreed. Waiting for the farmer to confirm the booking.') }}
                        @break
                    @case(JobApplication::STATUS_CONFIRMED) {{ __('The booking is confirmed.') }} @break
                    @case(JobApplication::STATUS_CANCELLED) {{ __('The booking was cancelled.') }} @break
                    @case(JobApplication::STATUS_REJECTED) {{ __('The farmer rejected this application.') }} @break
                    @default {{ __('This application was withdrawn.') }}
                @endswitch
            </h2>
            @if ($side === null)
                <p class="t-callout t-muted">{{ __(':leader applied for the group and negotiates for it. You are on the roster.', ['leader' => $application->applicant->name]) }}</p>
            @endif
            @if (! $jobOpen && $application->isOpen())
                <x-ui.alert tone="warning" :title="__('This job is closed or its date has passed')">{{ __('The wage can no longer be changed and the booking cannot be confirmed. The application can still be withdrawn or rejected.') }}</x-ui.alert>
            @endif

            @if ($busyWorkers->isNotEmpty())
                <x-ui.alert tone="warning" :title="__('Already booked on another job on this date')">{{ __(':names cannot be booked for this job, so this application cannot be confirmed.', ['names' => $busyWorkers->map(fn ($row) => $row->worker->name)->implode(', ')]) }}</x-ui.alert>
            @endif

            @if ($application->booking)
                <div><x-ui.button size="md" icon="badge-check" :href="route('bookings.show', $application->booking)">{{ __('View the booking') }}</x-ui.button></div>
            @endif
        </x-ui.card>

        {{-- The current terms: the pending offer, or the agreed one. --}}
        @if ($pending || $agreed)
            @php $current = $pending ?? $agreed; @endphp
            <x-ui.card @class(['stack', 'booking-agreed' => ! $pending])>
                <x-slot:title>{{ $pending ? __('Latest offer') : __('Agreed wage') }}</x-slot:title>
                <p class="booking-amount"><x-ui.price :amount="$current->amount" :decimals="2" /></p>
                <p>{{ $current->termsLabel() }}</p>
                @php $estimate = $current->estimate($application->headcount); @endphp
                @if ($estimate !== null)
                    <p class="t-callout t-muted">
                        {{ __('Estimate for :count worker(s) on the work date:', ['count' => $application->headcount]) }}
                        <x-ui.price :amount="$estimate" :decimals="2" />
                    </p>
                @else
                    <p class="t-callout t-muted">{{ __('No total is shown: a unit wage depends on how many units are finished.') }}</p>
                @endif
                @if ($pending)
                    <p class="t-caption t-muted">
                        {{ $pending->side === WageOffer::SIDE_FARMER ? __('Offered by the farmer.') : __('Offered by the worker side.') }}
                        {{ __($expired ? 'It could be accepted until :date.' : 'It can be accepted until :date.', ['date' => $pending->expiresAt()->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j F Y, g:i a')]) }}
                    </p>
                @endif

                @if ($canAccept && $jobOpen)
                    <form method="POST" action="{{ $updateUrl }}" class="booking-section">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="action" value="accept">
                        <input type="hidden" name="offer_id" value="{{ $pending->id }}">
                        <x-ui.button type="submit" size="md" icon="check">{{ __('Accept this offer') }}</x-ui.button>
                    </form>
                @endif

                @if ($canOffer && $jobOpen)
                    <form method="POST" action="{{ $updateUrl }}" class="stack booking-section">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="action" value="counter">
                        <input type="hidden" name="offer_id" value="{{ $pending->id }}">
                        <h3 class="t-title-3">{{ $canAccept ? __('Or make a counteroffer') : __('Make a new offer') }}</h3>
                        @include('worker-booking._wage-guidance')
                        @include('worker-booking._wage-fields', [
                            'amount' => $pending->amount, 'basis' => $pending->wage_basis, 'unit' => $pending->unit_label,
                            'scope' => $pending->task_scope, 'group' => $application->isGroup(),
                        ])
                        <div><x-ui.button type="submit" size="md" variant="secondary" icon="hand-coins">{{ $canAccept ? __('Send counteroffer') : __('Send new offer') }}</x-ui.button></div>
                    </form>
                @endif
            </x-ui.card>
        @endif

        {{-- Confirm: farmer only, after agreement. The server checks the places left again on a locked job row. --}}
        @if ($isFarmer && $application->status === JobApplication::STATUS_AGREED && $jobOpen)
            <x-ui.card class="stack">
                <x-slot:title>{{ __('Confirm the booking') }}</x-slot:title>
                <p>{{ __(':left of :total places are left. This application needs :count.', ['left' => $remaining, 'total' => $job->required_workers, 'count' => $application->headcount]) }}</p>
                @if ($application->headcount > $remaining)
                    <x-ui.alert tone="warning">{{ __('Not enough places are left. A group is never partly booked.') }}</x-ui.alert>
                @elseif ($busyWorkers->isEmpty())
                    <form method="POST" action="{{ route('farmer.jobs.bookings.store', $job) }}"
                        data-confirm="{{ __('Confirm this booking for :count worker(s)? Either side can cancel it until the day before the work.', ['count' => $application->headcount]) }}">
                        @csrf
                        <input type="hidden" name="application_id" value="{{ $application->id }}">
                        <x-ui.button type="submit" size="md" icon="badge-check">{{ __('Confirm booking') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        @endif

        {{-- Who will work. --}}
        <x-ui.card class="stack">
            <x-slot:title>{{ $application->isGroup() ? __('Group: :name', ['name' => $application->group_name]) : __('Worker') }}</x-slot:title>
            <ul class="booking-roster">
                @foreach ($application->workers as $row)
                    <li>{{ $row->worker->name }}@if ($row->worker_id === $application->applicant_id && $application->isGroup()) · {{ __('group leader') }}@endif</li>
                @endforeach
            </ul>
            <p class="t-callout t-muted">
                {{ trans_choice('{1} :count worker|[2,*] :count workers', $application->headcount, ['count' => $application->headcount]) }}
                @if ($application->isGroup() && ! $leaderWorks)
                    · {{ __(':leader represents the group but will not work.', ['leader' => $application->applicant->name]) }}
                @endif
            </p>
            @if ($application->note)
                <p class="job-text job-text--lines"><strong>{{ __('Note') }}:</strong> {{ $application->note }}</p>
            @endif
        </x-ui.card>

        <x-ui.card class="stack">
            <x-slot:title>{{ __('The job') }}</x-slot:title>
            <dl class="job-facts">
                <div><dt>{{ __('Work date') }}</dt><dd>{{ $job->work_date->translatedFormat('l, j F Y') }}</dd></div>
                <div><dt>{{ __('Location') }}</dt><dd>{{ $job->location }}</dd></div>
                <div><dt>{{ __('Workers needed') }}</dt><dd class="t-num">{{ $job->required_workers }}</dd></div>
                <div><dt>{{ __('Places left') }}</dt><dd class="t-num">{{ $remaining }}</dd></div>
                <div><dt>{{ __('Advertised wage') }}</dt><dd><x-ui.price :amount="$job->proposed_wage" /> {{ $job->wageLabel() }}</dd></div>
                <div><dt>{{ __('Posted by') }}</dt><dd>{{ $job->farmer->name }}</dd></div>
            </dl>
        </x-ui.card>

        <x-ui.card class="stack">
            <x-slot:title>{{ __('Negotiation history') }}</x-slot:title>
            @include('worker-booking._offer-history')
        </x-ui.card>

        {{-- F22: report a problem about this job, or about the booking once it is confirmed. Private to the person and administrators. --}}
        @php $complaintBooking = $application->booking; @endphp
        @can('create', [\App\Models\Complaint::class, $job, $complaintBooking])
            <div class="cluster">
                <x-ui.button size="md" variant="tertiary" icon="flag"
                    :href="route('complaints.create', $complaintBooking ? ['booking' => $complaintBooking->id] : ['job' => $job->id])">{{ __('Report a problem') }}</x-ui.button>
            </div>
        @endcan

        {{-- End the application: farmer rejects, applicant withdraws. Not possible after confirmation. --}}
        @if ($side !== null && $application->isOpen())
            <form method="POST" action="{{ $updateUrl }}"
                data-confirm="{{ $isFarmer ? __('Reject this application? This cannot be undone.') : __('Withdraw this application? This cannot be undone.') }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="action" value="{{ $isFarmer ? 'reject' : 'withdraw' }}">
                <x-ui.button type="submit" size="md" variant="danger" icon="x">{{ $isFarmer ? __('Reject application') : __('Withdraw application') }}</x-ui.button>
            </form>
        @endif
    </div>

    <x-slot:scripts><script src="{{ asset('js/farm-jobs.js') }}" defer></script></x-slot:scripts>
</x-layouts.app>
