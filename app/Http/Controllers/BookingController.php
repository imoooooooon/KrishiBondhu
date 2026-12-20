<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkerBooking\CancelBookingRequest;
use App\Http\Requests\WorkerBooking\CompletionRequest;
use App\Models\Booking;
use App\Models\FarmJob;
use App\Services\BookingLifecycleService;
use App\Services\WorkerBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F21: confirming bookings and viewing them. Routes: routes/modules/jobs.php (IA.md §5.7).
 * store: the job's farmer confirms an agreed application. index, show: the farmer, the applicant and booked workers.
 * cancel, reportCompletion, confirmCompletion: the farmer or the applicant (BookingPolicy::manage).
 */
class BookingController extends Controller
{
    /** Confirm a booking (farmer.jobs.bookings.store). The capacity check happens in the service, on a locked job row. */
    public function store(Request $request, FarmJob $job, WorkerBookingService $bookings): RedirectResponse
    {
        Gate::authorize('manageBookings', $job);
        $data = $request->validate(['application_id' => ['required', 'integer']]);

        $booking = $bookings->confirm($request->user(), $job, (int) $data['application_id']);

        return redirect()->route('bookings.show', $booking)->with('status', __('Booking confirmed. The workers can see it now.'));
    }

    /** Bookings I am part of, as a farmer or as a worker (bookings.index). */
    public function index(Request $request): View
    {
        $bookings = Booking::query()
            ->visibleTo($request->user())
            ->with(['job', 'applicant'])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(10);

        return view('worker-booking.bookings.index', ['bookings' => $bookings]);
    }

    /** One booking with the agreed terms and the booked workers (bookings.show). */
    public function show(Request $request, Booking $booking): View
    {
        Gate::authorize('view', $booking);
        $booking->load(['job', 'farmer', 'applicant', 'application.workers.worker', 'canceller', 'completionReporter']);

        return view('worker-booking.bookings.show', [
            'booking' => $booking,
            'viewer' => $request->user(),
            'side' => $booking->sideOf($request->user()),
        ]);
    }

    /** Cancel the booking with a reason, until the day before the work date (bookings.cancel). */
    public function cancel(CancelBookingRequest $request, Booking $booking, BookingLifecycleService $lifecycle): RedirectResponse
    {
        $lifecycle->cancel($request->user(), $booking, $request->validated('cancel_reason'));

        return redirect()->route('bookings.show', $booking)->with('status', __('Booking cancelled. The places on this job are free again.'));
    }

    /** Say the work is finished, with the units for a unit wage (bookings.completion.store). */
    public function reportCompletion(CompletionRequest $request, Booking $booking, BookingLifecycleService $lifecycle): RedirectResponse
    {
        $lifecycle->reportCompletion($request->user(), $booking, $request->units());

        return redirect()->route('bookings.show', $booking)->with('status', __('Saved. The other side can now confirm it.'));
    }

    /** Agree with the other side's report (bookings.completion.update). */
    public function confirmCompletion(CompletionRequest $request, Booking $booking, BookingLifecycleService $lifecycle): RedirectResponse
    {
        $lifecycle->confirmCompletion($request->user(), $booking, $request->units());

        return redirect()->route('bookings.show', $booking)->with('status', __('The work is completed and the final wage is saved.'));
    }
}
