<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkerBooking\ApplyForJobRequest;
use App\Http\Requests\WorkerBooking\FarmerRespondRequest;
use App\Http\Requests\WorkerBooking\RespondToApplicationRequest;
use App\Http\Requests\WorkerBooking\WorkerRespondRequest;
use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\JobApplicationWorker;
use App\Models\WorkerGroup;
use App\Services\WageGuidanceService;
use App\Services\WorkerBookingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F21: job applications and wage negotiation. Routes: routes/modules/jobs.php (IA.md §5.7).
 * Worker side: store (apply), index, show, update (accept / counter / withdraw).
 * Farmer side: farmerIndex, farmerShow, farmerUpdate (accept / counter / reject).
 * Rules live elsewhere: who may act -> JobApplicationPolicy, input -> Form Requests, changes -> WorkerBookingService.
 */
class JobApplicationController extends Controller
{
    public function __construct(private readonly WorkerBookingService $bookings, private readonly WageGuidanceService $guidance) {}

    /** Apply for a job, alone or for a group (jobs.applications.store). */
    public function store(ApplyForJobRequest $request, FarmJob $job): RedirectResponse
    {
        $groupId = $request->validated('worker_group_id');

        $application = $this->bookings->apply(
            $request->user(),
            $job,
            $request->wageTerms(),
            $request->validated('note'),
            $groupId ? WorkerGroup::findOrFail($groupId) : null,
            $request->validated('member_ids') ?? [],
            $request->boolean('leader_works'),
        );

        return redirect()->route('worker.applications.show', $application)
            ->with('status', __('Application sent. The farmer can now accept your wage or make a counteroffer.'));
    }

    /** Applications I sent, and group applications I am on; ?filter=your-turn: only those waiting for my answer (worker.applications.index). */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', JobApplication::class);
        $user = $request->user();
        $yourTurn = $request->query('filter') === 'your-turn';

        $applications = JobApplication::query()
            ->where(fn (Builder $query) => $query->where('applicant_id', $user->id)
                ->orWhereHas('workers', fn (Builder $roster) => $roster->where('worker_id', $user->id)))
            ->when($yourTurn, fn (Builder $query) => $query->waitingForWorker($user))
            ->with(['job', 'applicant', 'offers'])
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('worker-booking.applications.index', [
            'applications' => $applications,
            'yourTurn' => $yourTurn,
            'yourTurnCount' => JobApplication::query()->waitingForWorker($user)->count(),
        ]);
    }

    /** One application with its roster and negotiation history, for the worker side (worker.applications.show). */
    public function show(Request $request, JobApplication $application): View
    {
        Gate::authorize('view', $application);

        return $this->showPage($request, $application);
    }

    /** The applicant answers: accept, counter or withdraw (worker.applications.update). */
    public function update(WorkerRespondRequest $request, JobApplication $application): RedirectResponse
    {
        $this->respond($request, $application);

        return redirect()->route('worker.applications.show', $application)->with('status', $this->doneMessage($request));
    }

    /** All applications for one of my jobs, with the places left (farmer.jobs.applications.index). */
    public function farmerIndex(FarmJob $job): View
    {
        Gate::authorize('manageBookings', $job);

        $applications = $job->applications()
            ->with(['applicant', 'offers'])
            ->orderByRaw("FIELD(status, 'agreed', 'negotiating', 'confirmed', 'rejected', 'withdrawn', 'cancelled')") // what needs the farmer first
            ->orderBy('id')
            ->get();

        return view('worker-booking.applications.farmer-index', [
            'job' => $job,
            'applications' => $applications,
            'booked' => $job->bookedWorkers(),
        ]);
    }

    /** One application for the job's farmer (farmer.jobs.applications.show). The route makes sure it belongs to $job. */
    public function farmerShow(Request $request, FarmJob $job, JobApplication $application): View
    {
        Gate::authorize('manageBookings', $job);

        return $this->showPage($request, $application);
    }

    /** The farmer answers: accept, counter or reject (farmer.jobs.applications.update). */
    public function farmerUpdate(FarmerRespondRequest $request, FarmJob $job, JobApplication $application): RedirectResponse
    {
        $this->respond($request, $application);

        return redirect()->route('farmer.jobs.applications.show', [$job, $application])->with('status', $this->doneMessage($request));
    }

    private function respond(RespondToApplicationRequest $request, JobApplication $application): void
    {
        if ($request->isEnding()) {
            $this->bookings->end($request->user(), $application);

            return;
        }

        $action = $request->validated('action');
        $this->bookings->respond(
            $request->user(),
            $application,
            $action,
            (int) $request->validated('offer_id'),
            $action === 'counter' ? $request->wageTerms() : null,
        );
    }

    private function doneMessage(RespondToApplicationRequest $request): string
    {
        return match ($request->validated('action')) {
            'accept' => __('Offer accepted. The wage is agreed; the farmer can now confirm the booking.'),
            'counter' => __('Counteroffer sent. The other side can now accept it or counter again.'),
            'reject' => __('Application rejected.'),
            default => __('Application withdrawn.'),
        };
    }

    private function showPage(Request $request, JobApplication $application): View
    {
        $application->load(['job.farmer', 'applicant', 'workers.worker', 'offers.proposer', 'offers.responder', 'booking']);
        $job = $application->job;

        return view('worker-booking.applications.show', [
            'application' => $application,
            'job' => $job,
            'side' => $application->sideOf($request->user()),
            'pending' => $application->pendingOffer(),
            'remaining' => $job->remainingWorkers(),
            'guidance' => $this->guidance->for($job->work_type, $job->wage_basis, $job->unit_label),
            // Roster workers with a booking on another job that day: the farmer cannot confirm while there are any.
            'busyWorkers' => $application->isOpen()
                ? JobApplicationWorker::alreadyBookedOn($application->workers->pluck('worker_id')->all(), $job->work_date->toDateString())
                : collect(),
        ]);
    }
}
