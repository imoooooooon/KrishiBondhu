<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\JobApplicationWorker;
use App\Models\User;
use App\Models\WageOffer;
use App\Models\WorkerGroup;
use App\Models\WorkerGroupMember;
use App\Notifications\JobActivity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * F21 up to the booking: applying, answering wage offers, ending an application and confirming a booking.
 * What happens to a booking afterwards (cancelling, finished work) is in BookingLifecycleService.
 * Controllers call this after the policy and the Form Request have checked who is asking and the input format.
 *
 * The pattern used in every write (the same idea as F3's NegotiationService):
 *  1. Start a transaction and lock the JOB row first (SELECT ... FOR UPDATE), then the application, then its offer.
 *     Always this order, so two requests never wait for each other forever (deadlock). Confirmations, answers and
 *     F20 job edits all lock the job row, so for one job they happen one after another, never at the same time.
 *  2. Re-read everything on the locked rows and check again: who is asking, the status, which offer is pending,
 *     the remaining capacity. A button the page showed earlier proves nothing.
 *  3. Make all the changes, or none (any exception rolls the whole transaction back).
 * Unique keys in the database (see the migration) are the last guard: if two requests still slip past the checks,
 * the second insert fails and is turned into a friendly message.
 *
 * Problems the person can fix are thrown as ValidationException, so they return to the page with the reason.
 */
class WorkerBookingService
{
    /**
     * A worker applies for themselves, or a group leader applies for chosen members of their group.
     * The applicant's first offer opens the negotiation.
     *
     * @param  array{amount: string, wage_basis: string, unit_label: ?string, task_scope: ?string}  $terms
     * @param  list<int>  $memberIds  group applications: the chosen members' user ids
     */
    public function apply(User $applicant, FarmJob $job, array $terms, ?string $note,
        ?WorkerGroup $group = null, array $memberIds = [], bool $leaderWorks = false): JobApplication
    {
        try {
            return DB::transaction(function () use ($applicant, $job, $terms, $note, $group, $memberIds, $leaderWorks) {
                $locked = $this->lockJob($job->id);
                $this->assertJobTakesWork($locked);

                if ($applicant->id === $locked->farmer_id) {
                    $this->fail('application', __('You cannot apply for your own job.'));
                }

                $roster = $group === null ? [$applicant->id] : $this->groupRoster($applicant, $group, $memberIds, $leaderWorks);

                if (in_array($locked->farmer_id, $roster, true)) {
                    $this->fail('members', __('The farmer who posted this job cannot be on the roster.'));
                }

                if (JobApplication::query()->where('farm_job_id', $locked->id)->where('applicant_id', $applicant->id)->whereNotNull('active_slot')->exists()) {
                    $this->fail('application', __('You already have an application for this job. Open it from My applications.'));
                }

                // Nobody may be in two live applications for one job, e.g. alone AND in a group. Name them.
                $busy = JobApplicationWorker::query()->with('worker')
                    ->where('farm_job_id', $locked->id)->whereNotNull('active_slot')->whereIn('worker_id', $roster)->get();
                if ($busy->isNotEmpty()) {
                    $this->fail('members', __('Already in another application for this job: :names', [
                        'names' => $busy->map(fn ($row) => $row->worker->name)->implode(', '),
                    ]));
                }

                // An early, friendly check. confirm() checks again under a lock, because a booking can be made in between.
                $this->assertNobodyBookedElsewhere($roster, $locked, 'members');

                $remaining = $this->remainingWorkers($locked);
                if (count($roster) > $remaining) {
                    $this->fail('members', __('This job has :remaining place(s) left, but your application has :count worker(s).', [
                        'remaining' => $remaining, 'count' => count($roster),
                    ]));
                }

                $application = new JobApplication;
                $application->forceFill([
                    'farm_job_id' => $locked->id,
                    'applicant_id' => $applicant->id,
                    'worker_group_id' => $group?->id,
                    'group_name' => $group?->name,
                    'headcount' => count($roster),
                    'note' => $note,
                    'status' => JobApplication::STATUS_NEGOTIATING,
                    'active_slot' => 1,
                ])->save();

                foreach ($roster as $workerId) {
                    (new JobApplicationWorker)->forceFill([
                        'job_application_id' => $application->id,
                        'farm_job_id' => $locked->id,
                        'worker_id' => $workerId,
                        'active_slot' => 1,
                    ])->save();
                }

                $this->addOffer($application, $applicant, WageOffer::SIDE_WORKER, $this->cleanTerms($terms, $group !== null));

                $application->setRelation('job', $locked);
                JobActivity::application($application, $applicant, $application->isGroup() ? 'group_applied' : 'applied');

                return $application;
            });
        } catch (UniqueConstraintViolationException) {
            // Two copies of the form (double tap) or two tabs raced past the checks above; the unique keys let one in.
            $this->fail('application', __('You or someone on this roster already applied for this job. Open it from My applications.'));
        }
    }

    /**
     * The other side answers the PENDING offer: "accept" (the wage is agreed) or "counter" (a new offer replaces it).
     * $offerId is the offer the person saw on their page. If it is no longer the pending one, nothing changes.
     * An offer older than WageOffer::VALID_HOURS cannot be accepted; then its own author may also send a new one.
     *
     * @param  array{amount: string, wage_basis: string, unit_label: ?string, task_scope: ?string}|null  $terms  counter only
     */
    public function respond(User $actor, JobApplication $application, string $action, int $offerId, ?array $terms = null): JobApplication
    {
        if (! in_array($action, ['accept', 'counter'], true)) {
            throw new InvalidArgumentException("Unknown wage action [$action].");
        }

        return DB::transaction(function () use ($actor, $application, $action, $offerId, $terms) {
            [$job, $locked] = $this->lockApplication($application);
            $side = $this->sideOrDeny($locked, $actor);

            if ($locked->status !== JobApplication::STATUS_NEGOTIATING) {
                $this->fail('offer', match ($locked->status) {
                    JobApplication::STATUS_AGREED => __('The wage is already agreed. Nothing more can be changed before the farmer confirms.'),
                    JobApplication::STATUS_CONFIRMED => __('This booking is already confirmed.'),
                    default => __('This application has ended.'),
                });
            }
            $this->assertJobTakesWork($job);

            $pending = WageOffer::query()->where('job_application_id', $locked->id)->whereNotNull('pending_slot')->lockForUpdate()->first();
            if ($pending === null || $pending->id !== $offerId) {
                $this->fail('offer', __('This offer was already answered or replaced. Check the latest offer below and answer again.'));
            }
            $expired = $pending->isExpired();
            if ($pending->side === $side && ! $expired) {
                $this->fail('offer', __('You made this offer. Wait for the other side to answer it.'));
            }

            if ($expired && $action === 'accept') {
                $this->fail('offer', __('This offer has expired. Send a new offer instead.'));
            }

            $this->close($pending, match (true) {
                $action === 'accept' => WageOffer::STATUS_ACCEPTED,
                $expired => WageOffer::STATUS_EXPIRED,
                default => WageOffer::STATUS_SUPERSEDED,
            }, $actor);

            if ($action === 'accept') {
                $locked->status = JobApplication::STATUS_AGREED;
                $locked->save();
            } else {
                $this->addOffer($locked, $actor, $side, $this->cleanTerms((array) $terms, $locked->isGroup()));
                $locked->touch();
            }

            JobActivity::application($locked, $actor, $action === 'accept' ? 'agreed' : 'countered');

            return $locked;
        });
    }

    /**
     * End an application before it is confirmed: the farmer REJECTS it, or the applicant WITHDRAWS it.
     * The pending offer, if any, is closed too, and the people on the roster may apply again.
     */
    public function end(User $actor, JobApplication $application): JobApplication
    {
        return DB::transaction(function () use ($actor, $application) {
            [, $locked] = $this->lockApplication($application);
            $side = $this->sideOrDeny($locked, $actor);

            if (! $locked->isOpen()) {
                $this->fail('application', $locked->status === JobApplication::STATUS_CONFIRMED
                    ? __('This booking is already confirmed. You can cancel it from the booking page.')
                    : __('This application has already ended.'));
            }

            $pending = WageOffer::query()->where('job_application_id', $locked->id)->whereNotNull('pending_slot')->lockForUpdate()->first();
            if ($pending !== null) {
                $this->close($pending, $pending->side === $side ? WageOffer::STATUS_WITHDRAWN : WageOffer::STATUS_REJECTED, $actor);
            }

            $locked->forceFill([
                'status' => $side === WageOffer::SIDE_FARMER ? JobApplication::STATUS_REJECTED : JobApplication::STATUS_WITHDRAWN,
                'active_slot' => null,
                'ended_by_id' => $actor->id,
                'ended_at' => now(),
            ])->save();
            JobApplicationWorker::query()->where('job_application_id', $locked->id)->update(['active_slot' => null]);
            JobActivity::application($locked, $actor, $locked->status);

            return $locked;
        });
    }

    /**
     * The job's farmer confirms an application whose wage is agreed. The whole roster must fit in the remaining
     * places; a group is never partly booked. Creates the booking with a copy of the agreed terms.
     */
    public function confirm(User $farmer, FarmJob $job, int $applicationId): Booking
    {
        try {
            return DB::transaction(function () use ($farmer, $job, $applicationId) {
                // 1. Lock the job row. A second confirmation for this job now waits here until this one commits.
                $locked = $this->lockJob($job->id);
                if ($locked->farmer_id !== $farmer->id) {
                    throw new AuthorizationException(__('Only the farmer who posted this job can confirm bookings.'));
                }

                // 2. Re-read the application on the locked job (an id from another job is "not found").
                $application = JobApplication::query()->whereKey($applicationId)->where('farm_job_id', $locked->id)->lockForUpdate()->first()
                    ?? throw (new ModelNotFoundException)->setModel(JobApplication::class, [$applicationId]);

                // 3. Check its state.
                if ($application->status === JobApplication::STATUS_CONFIRMED) {
                    $this->fail('booking', __('This application is already confirmed. Nothing new was booked.'));
                }
                if ($application->status !== JobApplication::STATUS_AGREED) {
                    $this->fail('booking', $application->isOpen()
                        ? __('Agree on the wage first: one side must accept the other side\'s offer before you can confirm.')
                        : __('This application has ended and cannot be confirmed.'));
                }
                $this->assertJobTakesWork($locked);

                // 4. Nobody on the roster may be booked on another job that day. Two farmers lock two different JOB rows,
                //    so the job lock does not stop them booking one worker at the same moment: lock the people too.
                $roster = $this->lockPeople($application, $locked);
                $this->assertNobodyBookedElsewhere($roster, $locked, 'booking');

                $offer = WageOffer::query()->where('job_application_id', $application->id)->where('status', WageOffer::STATUS_ACCEPTED)->firstOrFail();
                $headcount = count($roster);

                // 5. The whole roster must fit. No partial group bookings.
                $remaining = $this->remainingWorkers($locked);
                if ($headcount > $remaining) {
                    $this->fail('booking', __('Only :remaining place(s) are left, but this application has :count worker(s). Nothing was booked.', [
                        'remaining' => $remaining, 'count' => $headcount,
                    ]));
                }

                // 6. Create the booking (terms copied) and mark the application, in the same transaction.
                $booking = new Booking;
                $booking->forceFill([
                    'job_application_id' => $application->id,
                    'farm_job_id' => $locked->id,
                    'farmer_id' => $locked->farmer_id,
                    'applicant_id' => $application->applicant_id,
                    'worker_group_id' => $application->worker_group_id,
                    'group_name' => $application->group_name,
                    'wage_offer_id' => $offer->id,
                    'headcount' => $headcount,
                    'wage_amount' => $offer->amount,
                    'wage_basis' => $offer->wage_basis,
                    'unit_label' => $offer->unit_label,
                    'task_scope' => $offer->task_scope,
                    'work_date' => $locked->work_date,
                    'status' => Booking::STATUS_CONFIRMED,
                    'confirmed_at' => now(),
                ])->save();

                $application->status = JobApplication::STATUS_CONFIRMED;
                $application->save();

                $booking->setRelation('job', $locked);
                JobActivity::booking($booking, $farmer, 'confirmed');

                return $booking;
            });
        } catch (UniqueConstraintViolationException) {
            // Two confirmations of the same application: bookings.job_application_id is unique, so only one exists.
            $this->fail('booking', __('This application is already confirmed. Nothing new was booked.'));
        }
    }

    /**
     * Workers already booked, read with a LOCKING read. MySQL's default isolation (REPEATABLE READ) gives a plain
     * SELECT the snapshot taken at the transaction's first plain read, which can be older than the latest commit;
     * FOR UPDATE always reads the latest committed bookings and holds them until we commit. Together with the job-row
     * lock (every booking insert holds it), this number cannot change before we commit. Either lock alone already
     * stops the overbooking race in BookingConcurrencyTest; both are kept so a later code change cannot quietly undo it.
     */
    private function remainingWorkers(FarmJob $lockedJob): int
    {
        $booked = (int) Booking::query()->where('farm_job_id', $lockedJob->id)
            ->where('status', Booking::STATUS_CONFIRMED)->lockForUpdate()->sum('headcount');

        return max(0, $lockedJob->required_workers - $booked);
    }

    /**
     * Lock the user rows of everyone in this application and return the roster's worker ids. A second confirmation
     * that shares a worker waits here until the first one commits, and then sees its booking.
     *
     * - Always in id order, so two confirmations never wait for each other (deadlock). The applicant and the farmer are
     *   included because inserting the booking locks their rows too (foreign keys).
     * - The roster is read with a LOCKING read on purpose. In MySQL the first plain SELECT of a transaction fixes the
     *   snapshot that later plain SELECTs see. Nothing before this point may be a plain SELECT, or the check that
     *   follows could miss a booking committed while we waited (BookingConcurrencyTest covers this).
     *
     * @return list<int>
     */
    private function lockPeople(JobApplication $application, FarmJob $job): array
    {
        $roster = JobApplicationWorker::query()->where('job_application_id', $application->id)
            ->lockForUpdate()->pluck('worker_id')->all();
        $people = array_unique([...$roster, $application->applicant_id, $job->farmer_id]);
        User::query()->whereKey($people)->orderBy('id')->lockForUpdate()->pluck('id');

        return $roster;
    }

    /** @param  list<int>  $workerIds */
    private function assertNobodyBookedElsewhere(array $workerIds, FarmJob $job, string $errorKey): void
    {
        $busy = JobApplicationWorker::alreadyBookedOn($workerIds, $job->work_date->toDateString());
        if ($busy->isNotEmpty()) {
            $this->fail($errorKey, __('Already booked on another job on this date: :names. Nothing was saved.', [
                'names' => $busy->map(fn ($row) => $row->worker->name)->implode(', '),
            ]));
        }
    }

    /**
     * The roster for a group application: the chosen ACTIVE members, plus the leader if the leader will work.
     *
     * @param  list<int>  $memberIds
     * @return list<int>
     */
    private function groupRoster(User $leader, WorkerGroup $group, array $memberIds, bool $leaderWorks): array
    {
        if (! $group->isLedBy($leader)) {
            throw new AuthorizationException(__('Only the group leader can apply for this group.'));
        }

        $memberIds = array_values(array_unique(array_map('intval', $memberIds)));
        // Locked, so a member cannot leave the group halfway through this application.
        $active = WorkerGroupMember::query()->where('worker_group_id', $group->id)
            ->where('status', WorkerGroupMember::STATUS_ACTIVE)->whereIn('worker_id', $memberIds)
            ->lockForUpdate()->pluck('worker_id')->all();

        if (count($active) !== count($memberIds)) {
            $this->fail('members', __('Choose only workers who have accepted your invitation to this group.'));
        }

        $roster = $leaderWorks ? array_merge([$leader->id], $memberIds) : $memberIds;
        if ($roster === []) {
            $this->fail('members', __('Choose at least one worker for the roster.'));
        }

        return array_values(array_unique($roster));
    }

    /**
     * Keep only the fields that belong to the wage basis: a unit only for unit wages, a task scope only for task
     * wages. A single worker's task wage is always "per worker".
     */
    private function cleanTerms(array $terms, bool $isGroup): array
    {
        $basis = $terms['wage_basis'];

        return [
            'amount' => (string) $terms['amount'],
            'wage_basis' => $basis,
            'unit_label' => $basis === 'unit' ? $terms['unit_label'] : null,
            'task_scope' => $basis === 'task'
                ? ($isGroup ? ($terms['task_scope'] ?? WageOffer::SCOPE_PER_WORKER) : WageOffer::SCOPE_PER_WORKER)
                : null,
        ];
    }

    private function addOffer(JobApplication $application, User $proposer, string $side, array $terms): WageOffer
    {
        $offer = new WageOffer;
        $offer->forceFill($terms + [
            'job_application_id' => $application->id,
            'proposed_by_id' => $proposer->id,
            'side' => $side,
            'status' => WageOffer::STATUS_PENDING,
            'pending_slot' => 1,
        ])->save();

        return $offer;
    }

    /** Close a pending offer. pending_slot = NULL frees the "one pending offer" unique key for the next offer. */
    private function close(WageOffer $offer, string $status, User $by): void
    {
        $offer->forceFill([
            'status' => $status,
            'pending_slot' => null,
            'responded_by_id' => $by->id,
            'responded_at' => now(),
        ])->save();
    }

    /** SELECT ... FOR UPDATE on the job row: the first lock of every F21 write. */
    private function lockJob(int $jobId): FarmJob
    {
        return FarmJob::query()->whereKey($jobId)->lockForUpdate()->firstOrFail();
    }

    /** @return array{0: FarmJob, 1: JobApplication} the locked job and application, in that order */
    private function lockApplication(JobApplication $application): array
    {
        $job = $this->lockJob($application->farm_job_id);
        $locked = JobApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
        $locked->setRelation('job', $job);

        return [$job, $locked];
    }

    /** The actor's side (farmer or worker). Anyone else, including workers only on the roster, is refused. */
    private function sideOrDeny(JobApplication $application, User $actor): string
    {
        return $application->sideOf($actor)
            ?? throw new AuthorizationException(__('Only the farmer and the applicant can change this application.'));
    }

    /** New applications, offers and confirmations need the job to be open and its date not passed. */
    private function assertJobTakesWork(FarmJob $job): void
    {
        if (! $job->isAvailable()) {
            $this->fail('job', __('This job is closed or its work date has passed, so it no longer takes applications or bookings.'));
        }
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
