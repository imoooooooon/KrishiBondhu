<?php

namespace App\Http\Controllers;

use App\Http\Requests\Complaints\StoreComplaintRequest;
use App\Models\Complaint;
use App\Services\ComplaintService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * F22 for farmers and workers: report a problem with a job or booking, and follow the answer.
 * Routes: complaints.* in routes/modules/jobs.php (IA.md §5.7). Administrators use Admin\ComplaintController.
 */
class ComplaintController extends Controller
{
    /** My complaints, newest first (complaints.index). Only the ones this person wrote. */
    public function index(Request $request): View
    {
        $complaints = Complaint::query()
            ->writtenBy($request->user())
            ->with('job')
            ->orderByDesc('id')
            ->paginate(10);

        return view('complaints.index', ['complaints' => $complaints]);
    }

    /**
     * The complaint form (complaints.create?job=ID or ?booking=ID), reached from the job, application or booking page.
     * Opened without either, it sends the person to their list, which explains where to start.
     */
    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->filled('job') && ! $request->filled('booking')) {
            return redirect()->route('complaints.index')
                ->with('status', __('Open the job, application or booking the problem is about, then choose “Report a problem”.'));
        }

        [$job, $booking] = StoreComplaintRequest::resolveContext($request->query('job'), $request->query('booking'));
        abort_if($job === null, 404);
        Gate::authorize('create', [Complaint::class, $job, $booking]);

        // Made by the server for each new form: sending the same form twice saves one complaint.
        $previous = old('submission_token');

        return view('complaints.create', [
            'job' => $job,
            'booking' => $booking,
            'submissionToken' => Str::isUuid($previous) ? $previous : (string) Str::uuid(),
        ]);
    }

    /** Save the complaint (complaints.store). Eligibility and input were checked by StoreComplaintRequest. */
    public function store(StoreComplaintRequest $request, ComplaintService $complaints): RedirectResponse
    {
        [$job, $booking] = $request->context();

        [$complaint, $created] = $complaints->submit(
            $request->user(),
            $job,
            $booking,
            $request->validated('subject'),
            $request->validated('description'),
            $request->validated('submission_token'),
        );

        return redirect()->route('complaints.show', $complaint)->with('status', $created
            ? __('Your complaint was sent. An administrator will review it; their answer will appear on this page.')
            : __('This complaint was already sent. It was not sent twice.'));
    }

    /** One of my complaints with its full history (complaints.show). Anyone else gets 404. */
    public function show(Request $request, Complaint $complaint): View
    {
        Gate::authorize('view', $complaint);
        $complaint->load(['job', 'booking', 'updates.actor']);

        return view('complaints.show', [
            'complaint' => $complaint,
            // Links only where the person can still open the page: a closed or past job is hidden from workers (F20).
            'jobUrl' => Gate::allows('view', $complaint->job) ? route('jobs.show', $complaint->job) : null,
            'bookingUrl' => $complaint->booking && Gate::allows('view', $complaint->booking) ? route('bookings.show', $complaint->booking) : null,
        ]);
    }
}
