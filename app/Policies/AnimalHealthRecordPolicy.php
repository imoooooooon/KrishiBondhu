<?php

namespace App\Policies;

use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may use animal health guidance (F17). Laravel finds this class by its name
 * (AnimalHealthRecord -> AnimalHealthRecordPolicy). Every route asks it, so hiding a button is never the only check.
 *
 * - History, form and submitting: the Farmer role (other roles may be held too), otherwise 403.
 * - One assessment: only the farmer who made it. Another farmer gets 404, so the response does not even confirm that
 *   the assessment exists.
 * - Administrators and veterinarians get no automatic access: the project has no rule for them on private records yet.
 */
class AnimalHealthRecordPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(Role::FARMER);
    }

    public function view(User $user, AnimalHealthRecord $record): Response
    {
        if (! $user->hasRole(Role::FARMER)) {
            return Response::deny(); // 403: this account has no animal health workspace
        }

        return $user->id === $record->farmer_id ? Response::allow() : Response::denyAsNotFound();
    }
}
