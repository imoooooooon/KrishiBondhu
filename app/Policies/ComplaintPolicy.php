<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\FarmJob;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with a complaint (F22). Laravel finds this class by its name (Complaint -> ComplaintPolicy).
 * A role alone is never enough: complaining needs a real part in the job or booking, and reading needs authorship
 * (or the administrator role without a conflict of interest). Strangers get "404 Not Found", so they cannot even
 * learn that a complaint or a booking with that number exists.
 */
class ComplaintPolicy
{
    /**
     * Complain about $job, or about $booking (one booking of $job).
     * Job: its farmer, or anyone who applied for it or was on an application's roster (any status).
     * Booking: its farmer, its applicant or group leader, or a worker booked on it (the roster copied by F21).
     */
    public function create(User $user, FarmJob $job, ?Booking $booking = null): Response
    {
        $allowed = $booking !== null
            ? $booking->farm_job_id === $job->id && $booking->involves($user)
            : $job->involves($user);

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    /** "My complaints" and one's own complaint page: only the person who wrote it. */
    public function view(User $user, Complaint $complaint): Response
    {
        return $user->id === $complaint->complainant_id ? Response::allow() : Response::denyAsNotFound();
    }

    /** The administrators' complaint list. */
    public function review(User $user): Response
    {
        return $user->hasRole(Role::ADMIN)
            ? Response::allow()
            : Response::deny(__('Only administrators can review complaints.'));
    }

    /**
     * Open one complaint as an administrator, and respond to it. Not allowed for an administrator who wrote it or
     * who takes part in its job (as the farmer, an applicant or a booked worker): another administrator handles it.
     * Non-administrators get 404, like any other private record.
     */
    public function handle(User $user, Complaint $complaint): Response
    {
        if (! $user->hasRole(Role::ADMIN)) {
            return Response::denyAsNotFound();
        }

        return $this->isInvolved($user, $complaint)
            ? Response::deny(__('You are part of this complaint or its job, so another administrator must handle it.'))
            : Response::allow();
    }

    private function isInvolved(User $admin, Complaint $complaint): bool
    {
        return $admin->id === $complaint->complainant_id || $complaint->job->involves($admin);
    }
}
