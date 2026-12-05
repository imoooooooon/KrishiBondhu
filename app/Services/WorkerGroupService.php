<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use App\Models\WorkerGroup;
use App\Models\WorkerGroupMember;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Group membership rules (F21). Consent comes first: a leader can only INVITE; the worker must ACCEPT before they
 * can be put on any application. Who may call each method is checked first by WorkerGroupPolicy.
 */
class WorkerGroupService
{
    /** The leader invites a registered worker, found by their mobile number (the login identifier). */
    public function invite(WorkerGroup $group, string $phone): WorkerGroupMember
    {
        $worker = User::query()->where('phone', PhoneNumber::normalize($phone))->first();

        if ($worker === null || ! $worker->hasRole(Role::WORKER)) {
            throw ValidationException::withMessages(['phone' => __('No agricultural worker account uses this mobile number.')]);
        }
        if ($group->isLedBy($worker)) {
            throw ValidationException::withMessages(['phone' => __('You lead this group. You choose whether you work when you apply for a job.')]);
        }

        try {
            $member = new WorkerGroupMember;
            $member->forceFill([
                'worker_group_id' => $group->id,
                'worker_id' => $worker->id,
                'status' => WorkerGroupMember::STATUS_INVITED,
            ])->save();

            return $member;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['phone' => __('This worker is already invited to or a member of this group.')]);
        }
    }

    /** The invited worker accepts. Accepting twice changes nothing. */
    public function accept(WorkerGroupMember $membership): void
    {
        if ($membership->isActive()) {
            return;
        }

        $membership->forceFill(['status' => WorkerGroupMember::STATUS_ACTIVE, 'joined_at' => now()])->save();
    }

    /**
     * Declining an invitation, leaving, or being removed by the leader. Applications already sent keep their roster
     * copy: the leader must withdraw such an application if this worker will no longer come.
     */
    public function remove(WorkerGroupMember $membership): void
    {
        $membership->delete();
    }
}
