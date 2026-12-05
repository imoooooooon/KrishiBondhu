<?php

namespace App\Policies;

use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may use crop disease identification (F16). Laravel finds this class by its name
 * (CropHealthRecord -> CropHealthRecordPolicy). Every route asks it, so hiding a button is never the only check.
 *
 * - History, form and submitting: the Farmer role (other roles may be held too), otherwise 403.
 * - One assessment: only the farmer who made it. Another farmer gets 404, so the response does not even
 *   confirm that the assessment exists.
 * - Administrators get no automatic access: the project has no admin rule for private farmer records yet.
 */
class CropHealthRecordPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(Role::FARMER);
    }

    /** The result page and the private photo. */
    public function view(User $user, CropHealthRecord $record): Response
    {
        if (! $user->hasRole(Role::FARMER)) {
            return Response::deny(); // 403: this account has no crop health workspace
        }

        return $user->id === $record->farmer_id ? Response::allow() : Response::denyAsNotFound();
    }

    /** Same people as view(). WHEN a retry is allowed is a rule of the record: CropHealthRecord::canRetry(). */
    public function retry(User $user, CropHealthRecord $record): Response
    {
        return $this->view($user, $record);
    }
}
