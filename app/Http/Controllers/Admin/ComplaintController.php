<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Complaints\RespondToComplaintRequest;
use App\Models\Complaint;
use App\Services\ComplaintService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F22 for administrators: review complaints, respond and update their status.
 * Routes: admin.complaints.* in routes/modules/admin.php (IA.md §5.9). The administrator role is checked by
 * ComplaintPolicy on every action, and complaints the administrator is involved in are left out (conflict of interest).
 */
class ComplaintController extends Controller
{
    /** Filters on the list (?status=). "open" = submitted or under review, the default. */
    public const FILTERS = ['open', Complaint::STATUS_SUBMITTED, Complaint::STATUS_UNDER_REVIEW, Complaint::STATUS_RESOLVED, 'all'];

    /** The complaint list (admin.complaints.index), newest first, 15 per page. */
    public function index(Request $request): View
    {
        Gate::authorize('review', Complaint::class);

        $filter = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : 'open';

        $complaints = Complaint::query()
            ->handleableBy($request->user())
            ->when($filter === 'open', fn (Builder $query) => $query->whereIn('status', [Complaint::STATUS_SUBMITTED, Complaint::STATUS_UNDER_REVIEW]))
            ->when(in_array($filter, Complaint::STATUSES, true), fn (Builder $query) => $query->where('status', $filter))
            ->with(['job', 'complainant'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('complaints.admin.index', ['complaints' => $complaints, 'filter' => $filter]);
    }

    /** One complaint with its job or booking, the history and the response form (admin.complaints.show). */
    public function show(Complaint $complaint): View
    {
        Gate::authorize('handle', $complaint);
        $complaint->load(['complainant', 'job.farmer', 'booking.applicant', 'updates.actor']);

        return view('complaints.admin.show', ['complaint' => $complaint]);
    }

    /** Save a response and/or a status change (admin.complaints.update). Stale forms are refused by the service. */
    public function update(RespondToComplaintRequest $request, Complaint $complaint, ComplaintService $complaints): RedirectResponse
    {
        $complaints->respond(
            $request->user(),
            $complaint,
            (int) $request->validated('version'),
            $request->validated('status'),
            $request->validated('response'),
        );

        return redirect()->route('admin.complaints.show', $complaint)
            ->with('status', __('Saved. The complainant can now see this update.'));
    }
}
