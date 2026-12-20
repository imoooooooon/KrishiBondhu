{{--
    One booking (route bookings.show). F21. Controller: BookingController@show.
    Shows the COPY of the agreed terms made at confirmation, so it never changes when the job is edited later.
    F22 complaints can quote the reference (BK-<id>). What can be done next (cancel, finish) is in _next-step.
--}}
<x-layouts.app :title="$booking->reference()" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <x-ui.page-header :title="$booking->job->title" :eyebrow="$booking->reference()" class="job-text">
        <x-slot:breadcrumbs><a href="{{ route('bookings.index') }}">{{ __('My bookings') }}</a></x-slot:breadcrumbs>
        <x-slot:actions><x-ui.badge :tone="$booking->statusTone()">{{ $booking->statusLabel() }}</x-ui.badge></x-slot:actions>
    </x-ui.page-header>

    @include('worker-booking._errors')

    <div class="stack stack-lg">
        @if ($booking->isCancelled())
            <x-ui.alert tone="warning" :title="__('This booking was cancelled')">
                <p>{{ __('By :name on :date.', ['name' => $booking->canceller->name, 'date' => $booking->cancelled_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j F Y, g:i a')]) }}</p>
                <p class="job-text job-text--lines"><strong>{{ __('Reason') }}:</strong> {{ $booking->cancel_reason }}</p>
            </x-ui.alert>
        @elseif ($booking->isCompleted())
            <x-ui.card class="stack booking-agreed">
                <x-slot:title>{{ __('Final wage') }}</x-slot:title>
                <p class="booking-amount"><x-ui.price :amount="$booking->final_wage" :decimals="2" /></p>
                @if ($booking->needsUnits())
                    <p>{{ __('For :units', ['units' => $booking->unitsLabel()]) }}</p>
                @endif
                <p class="t-callout t-muted">{{ __('Both sides confirmed on :date that the work is finished. Pay the wage directly: this website does not pay it.', ['date' => $booking->completed_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j F Y')]) }}</p>
            </x-ui.card>
        @endif

        <x-ui.card @class(['stack', 'booking-agreed' => ! $booking->isCancelled() && ! $booking->isCompleted()])>
            <x-slot:title>{{ __('Agreed wage') }}</x-slot:title>
            <p class="booking-amount"><x-ui.price :amount="$booking->wage_amount" :decimals="2" /></p>
            <p>{{ $booking->termsLabel() }}</p>
            @if ($booking->estimate() !== null)
                <p class="t-callout t-muted">{{ __('Estimate for :count worker(s) on the work date:', ['count' => $booking->headcount]) }} <x-ui.price :amount="$booking->estimate()" :decimals="2" /></p>
            @else
                <p class="t-callout t-muted">{{ __('No total is shown: a unit wage depends on how many units are finished.') }}</p>
            @endif
        </x-ui.card>

        <x-ui.card>
            <dl class="job-facts">
                <div><dt>{{ __('Work date') }}</dt><dd>{{ $booking->work_date->translatedFormat('l, j F Y') }}</dd></div>
                <div><dt>{{ __('Location') }}</dt><dd>{{ $booking->job->location }}</dd></div>
                <div><dt>{{ __('Farmer') }}</dt><dd>{{ $booking->farmer->name }}</dd></div>
                <div><dt>{{ $booking->group_name ? __('Group leader') : __('Worker') }}</dt><dd>{{ $booking->applicant->name }}</dd></div>
                @if ($booking->group_name)
                    <div><dt>{{ __('Group') }}</dt><dd>{{ $booking->group_name }}</dd></div>
                @endif
                <div><dt>{{ __('Workers booked') }}</dt><dd class="t-num">{{ $booking->headcount }}</dd></div>
                <div><dt>{{ __('Confirmed on') }}</dt><dd>{{ $booking->confirmed_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j F Y, g:i a') }}</dd></div>
            </dl>
        </x-ui.card>

        <x-ui.card class="stack">
            <x-slot:title>{{ __('Booked workers') }}</x-slot:title>
            <ul class="booking-roster">
                @foreach ($booking->application->workers as $row)
                    <li>{{ $row->worker->name }}</li>
                @endforeach
            </ul>
        </x-ui.card>

        @include('worker-booking.bookings._next-step')

        <div class="cluster">
            @if ($viewer->id === $booking->farmer_id)
                <x-ui.button size="md" variant="secondary" :href="route('farmer.jobs.applications.show', [$booking->job, $booking->application])">{{ __('Negotiation history') }}</x-ui.button>
            @else
                <x-ui.button size="md" variant="secondary" :href="route('worker.applications.show', $booking->application)">{{ __('Negotiation history') }}</x-ui.button>
            @endif
            {{-- F22: private to the person reporting and administrators. --}}
            <x-ui.button size="md" variant="tertiary" icon="flag" :href="route('complaints.create', ['booking' => $booking->id])">{{ __('Report a problem') }}</x-ui.button>
        </div>
    </div>

    <x-slot:scripts><script src="{{ asset('js/farm-jobs.js') }}" defer></script></x-slot:scripts>
</x-layouts.app>
