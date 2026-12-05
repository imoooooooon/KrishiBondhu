<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use App\Models\WorkerGroup;
use App\Models\WorkerGroupMember;
use Illuminate\Auth\Access\Response;

/** Who may do what with worker groups (F21). Strangers get "404 Not Found", so they learn nothing about a group. */
class WorkerGroupPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::WORKER);
    }

    /** Only agricultural workers can lead a group. */
    public function create(User $user): bool
    {
        return $user->hasRole(Role::WORKER);
    }

    /** The leader, and anyone invited to or in the group. */
    public function view(User $user, WorkerGroup $group): Response
    {
        return $group->isLedBy($user) || $group->membershipOf($user) !== null
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** Renaming and inviting: the leader only. */
    public function update(User $user, WorkerGroup $group): Response
    {
        return $this->leads($user, $group);
    }

    public function delete(User $user, WorkerGroup $group): Response
    {
        return $this->leads($user, $group);
    }

    /** The leader removes anyone; a worker can always take themselves out (decline or leave). */
    public function removeMember(User $user, WorkerGroup $group, WorkerGroupMember $member): Response
    {
        return $group->isLedBy($user) || $member->worker_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    private function leads(User $user, WorkerGroup $group): Response
    {
        if ($group->isLedBy($user)) {
            return Response::allow();
        }

        // A member may see the group but not change it (403); a stranger must not learn it exists (404).
        return $group->membershipOf($user) !== null ? Response::deny() : Response::denyAsNotFound();
    }
}
