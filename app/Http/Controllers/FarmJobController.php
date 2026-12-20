<?php

namespace App\Http\Controllers;

use App\Http\Requests\FarmJobs\SearchFarmJobsRequest;
use App\Http\Requests\FarmJobs\StoreFarmJobRequest;
use App\Http\Requests\FarmJobs\UpdateFarmJobRequest;
use App\Models\Booking;
use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\Role;
use App\Models\WorkerGroup;
use App\Services\WageGuidanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * F20: farm job posting and search. Routes: routes/modules/jobs.php (IA.md §5.7).
 * Public: index, show. Farmer (signed in): myJobs, create, store, edit, update, close.
 * Rules live elsewhere: who may act -> FarmJobPolicy, valid input -> Form Requests, queries -> FarmJob scopes.
 */
class FarmJobController extends Controller
{
    /** Browse and search available jobs (jobs.index). */
    public function index(SearchFarmJobsRequest $request): View
    {
        $filters = array_filter($request->validated(), fn ($value) => $value !== null);

        $jobs = FarmJob::query()
            ->available()
            ->search($filters)
            ->orderBy('work_date')   // soonest work first
            ->orderBy('id')          // same date: always the same order
            ->paginate(10)
            ->withQueryString();     // page links keep the filters

        return view('farm-jobs.index', ['jobs' => $jobs, 'filters' => $filters]);
    }

    /**
     * Job details (jobs.show, farmer.jobs.show). Closed and past jobs are visible to the owner only.
     * F21: the owner sees how many workers are booked; a worker sees their live application or the apply form,
     * with the groups they lead (only ACTIVE members can be put on a roster).
     */
    public function show(Request $request, FarmJob $job, WageGuidanceService $guidance): View
    {
        Gate::authorize('view', $job);
        $viewer = $request->user();
        $data = ['job' => $job->load('farmer'), 'booked' => null, 'myApplication' => null, 'myGroups' => collect(),
            'guidance' => $guidance->for($job->work_type, $job->wage_basis, $job->unit_label)];

        if ($viewer?->id === $job->farmer_id) {
            $data['booked'] = $job->bookedWorkers();
        } elseif ($viewer?->hasRole(Role::WORKER)) {
            $data['myApplication'] = $job->applications()->whereNotNull('active_slot')
                ->where(fn (Builder $query) => $query->where('applicant_id', $viewer->id)
                    ->orWhereHas('workers', fn (Builder $roster) => $roster->where('worker_id', $viewer->id)))
                ->first();
            $data['myGroups'] = WorkerGroup::query()->where('leader_id', $viewer->id)
                ->with(['activeMemberships.worker'])->orderBy('name')->get();
        }

        return view('farm-jobs.show', $data);
    }

    /**
     * The signed-in farmer's own jobs: open, closed and past (farmer.jobs.index).
     * F21: each card says how many applications wait for the farmer; ?filter=your-turn shows only those jobs.
     */
    public function myJobs(Request $request): View
    {
        Gate::authorize('create', FarmJob::class); // the farmer workspace needs the Farmer role

        $farmer = $request->user();
        $waiting = fn (Builder $application) => $application->waitingForFarmer($farmer);
        $yourTurn = $request->query('filter') === 'your-turn';

        $jobs = $farmer->farmJobs()
            ->withCount(['applications as waiting_count' => $waiting])
            ->when($yourTurn, fn (Builder $query) => $query->whereHas('applications', $waiting))
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('farm-jobs.mine', [
            'jobs' => $jobs,
            'yourTurn' => $yourTurn,
            'yourTurnCount' => JobApplication::query()->waitingForFarmer($farmer)->count(),
        ]);
    }

    /** The "Post a job" form (farmer.jobs.create). */
    public function create(): View
    {
        Gate::authorize('create', FarmJob::class);

        return view('farm-jobs.create');
    }

    /** Save a new job (farmer.jobs.store). The owner is always the signed-in user, never a form field. */
    public function store(StoreFarmJobRequest $request): RedirectResponse
    {
        $job = $request->user()->farmJobs()->create($request->jobData());

        return redirect()->route('farmer.jobs.show', $job)->with('status', __('Your job is posted. Workers can find it now.'));
    }

    /** The edit form (farmer.jobs.edit). */
    public function edit(FarmJob $job): View
    {
        Gate::authorize('update', $job);

        return view('farm-jobs.edit', ['job' => $job]);
    }

    /**
     * Save changes (farmer.jobs.update). UpdateFarmJobRequest checks ownership and the input.
     * F21: the job row is locked (the same lock WorkerBookingService takes before confirming a booking), so an edit
     * and a confirmation never run at the same time. Then: workers needed cannot go below the workers already
     * booked, and the work date cannot move once someone is booked. Agreed wages are copies in each booking,
     * so changing the advertised wage here never changes them.
     */
    public function update(UpdateFarmJobRequest $request, FarmJob $job): RedirectResponse
    {
        DB::transaction(function () use ($request, $job) {
            $locked = FarmJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $data = $request->jobData();
            $booked = (int) $locked->bookings()->where('status', Booking::STATUS_CONFIRMED)->lockForUpdate()->sum('headcount');

            if ((int) $data['required_workers'] < $booked) {
                throw ValidationException::withMessages(['required_workers' => __(':count workers are already booked, so the number of workers needed cannot be lower.', ['count' => $booked])]);
            }
            if ($booked > 0 && $data['work_date'] !== $locked->work_date->toDateString()) {
                throw ValidationException::withMessages(['work_date' => __('Workers are already booked for this date, so it cannot be changed.')]);
            }

            $locked->update($data);
        });

        return redirect()->route('farmer.jobs.show', $job)->with('status', __('Job updated.'));
    }

    /** End recruitment (farmer.jobs.close). The record stays; closing twice changes nothing. */
    public function close(FarmJob $job): RedirectResponse
    {
        Gate::authorize('close', $job);

        if (! $job->isClosed()) {
            $job->status = FarmJob::STATUS_CLOSED;
            $job->save();
        }

        return redirect()->route('farmer.jobs.index')->with('status', __('Job closed. Workers can no longer see it.'));
    }
}
