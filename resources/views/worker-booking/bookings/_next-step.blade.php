{{--
    What can be done with a confirmed booking now (F21). Included by bookings.show for both sides and booked workers.
    $side: "farmer", "worker" (applicant or group leader) or null (a booked worker: reads only).
    Before the work date: cancel, with a reason. From the work date on: one side reports the work finished, the other
    side confirms. The units go with the confirmation, so a number that changed meanwhile is never confirmed by mistake.
    BookingLifecycleService checks every rule again on locked rows.
--}}
@php $myReport = $booking->completion_reported_by_id === $viewer->id; @endphp
@if ($booking->awaitsCompletion())
    <x-ui.card class="stack" id="completion">
        <x-slot:title>{{ __('Finishing the work') }}</x-slot:title>
        @if ($booking->completionReported())
            <p>{{ __(':name said on :date that the work is finished.', [
                'name' => $booking->completionReporter->name,
                'date' => $booking->completion_reported_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j F Y, g:i a'),
            ]) }}</p>
            <dl class="job-facts">
                @if ($booking->needsUnits())
                    <div><dt>{{ __('Units finished') }}</dt><dd class="t-num">{{ $booking->unitsLabel() }}</dd></div>
                @endif
                <div><dt>{{ __('Final wage') }}</dt><dd><x-ui.price :amount="$booking->reportedTotal()" :decimals="2" /></dd></div>
            </dl>

            @if ($side !== null && ! $myReport)
                <form method="POST" action="{{ route('bookings.completion.update', $booking) }}"
                    data-confirm="{{ __('Confirm that the work is finished? This cannot be changed later.') }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="units_completed" value="{{ $booking->units_completed }}">
                    <x-ui.button type="submit" size="md" icon="circle-check">{{ __('Yes, this is right') }}</x-ui.button>
                </form>
                @unless ($booking->needsUnits())
                    <p class="t-callout t-muted">{{ __('Not finished? Do not confirm it. Talk to the other side, or report a problem below.') }}</p>
                @endunless
            @elseif ($side !== null)
                <p class="t-callout t-muted">{{ __('Waiting for the other side to confirm.') }}</p>
            @endif
        @else
            <p>{{ __('When the work is finished, the farmer or the worker side reports it here and the other side confirms it.') }}</p>
        @endif

        @if ($side !== null && ($booking->needsUnits() || ! $booking->completionReported()))
            <form method="POST" action="{{ route('bookings.completion.store', $booking) }}" @class(['stack', 'booking-section' => $booking->completionReported()])>
                @csrf
                @if ($booking->needsUnits())
                    <x-ui.field name="units_completed" type="number" inputmode="decimal" min="0.01" max="99999.99" step="0.01" required
                        :label="__('Units finished by all workers together (:unit)', ['unit' => $booking->unit_label])" :value="$booking->units_completed"
                        :hint="__('The final wage is this number × the agreed wage.')" />
                @endif
                <div>
                    <x-ui.button type="submit" size="md" :variant="$booking->completionReported() ? 'secondary' : 'primary'" :icon="$booking->completionReported() ? 'pencil' : 'check'">
                        {{ $booking->completionReported() ? __('Send a different number') : __('The work is finished') }}
                    </x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.card>
@elseif ($side !== null && $booking->canBeCancelled())
    <x-ui.card class="stack" id="cancel">
        <x-slot:title>{{ __('Cancel the booking') }}</x-slot:title>
        <p>{{ __('You can cancel until the day before the work date. The whole booking is cancelled, and its places are free again.') }}</p>
        <form method="POST" action="{{ route('bookings.cancel', $booking) }}" class="stack" data-confirm="{{ __('Cancel this booking? This cannot be undone.') }}">
            @csrf
            <x-ui.textarea name="cancel_reason" :label="__('Reason')" rows="2" minlength="5" maxlength="500" required
                :hint="__('The other side will read it.')" />
            <div><x-ui.button type="submit" size="md" variant="danger" icon="x">{{ __('Cancel booking') }}</x-ui.button></div>
        </form>
    </x-ui.card>
@endif
