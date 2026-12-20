<?php

namespace App\Policies;

use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleAgentPermissionService;
use Illuminate\Auth\Access\Response;

/** F7 access only: this does not change F6's owner-only cattle profile policy. */
class CattleAgentPermissionPolicy
{
    public function __construct(private readonly CattleAgentPermissionService $permissions) {}

    public function viewRecords(User $user, Cattle $cow): Response
    {
        if ($user->hasRole(Role::FARMER) && $user->id === $cow->farmer_id) {
            return Response::allow();
        }

        return $this->permissions->isSharedWith($user, $cow) ? Response::allow() : Response::denyAsNotFound();
    }

    public function recordService(User $user, Cattle $cow): Response
    {
        if (! $this->permissions->isSharedWith($user, $cow)) {
            return Response::denyAsNotFound();
        }

        return ! $cow->isArchived() && $cow->sex === 'female' ? Response::allow() : Response::deny();
    }
}
