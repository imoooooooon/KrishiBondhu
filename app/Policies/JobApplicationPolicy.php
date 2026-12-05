<?php

namespace App\Policies;

use App\Models\FarmJob;
use App\Models\JobApplication;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with job applications (F21). WorkerBookingService checks the same rules again on locked rows,
 * because a policy runs before the transaction and the data could change in between.
 */
class JobApplicationPolicy
{
    /** "My applications" and the groups area need the agricultural worker role. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::WORKER);
    }

    /** Applying needs the worker role, and nobody applies for their own job. */
    public function create(User $user, FarmJob $job): Response
    {
        if (! $user->hasRole(Role::WORKER)) {
            return Response::deny(__('Only agricultural worker accounts can apply for jobs.'));
        }

        return $user->id === $job->farmer_id
            ? Response::deny(__('You cannot apply for your own job.'))
            : Response::allow();
    }

    /** The job's farmer, the applicant (or group leader) and the workers on its roster. Others get 404. */
    public function view(User $user, JobApplication $application): Response
    {
        return $application->sideOf($user) !== null || $application->isOnRoster($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** Worker-side actions (accept, counter, withdraw): only the applicant or group leader. Roster members only read. */
    public function respondAsWorker(User $user, JobApplication $application): Response
    {
        return $user->id === $application->applicant_id ? Response::allow() : Response::denyAsNotFound();
    }

    /** Farmer-side actions (accept, counter, reject): only the farmer who posted the job. */
    public function respondAsFarmer(User $user, JobApplication $application): Response
    {
        return $user->id === $application->job->farmer_id ? Response::allow() : Response::denyAsNotFound();
    }
}
