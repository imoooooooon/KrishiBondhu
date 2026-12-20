<?php

namespace App\Policies;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class PregnancyRecordPolicy
{
    public function viewAny(User $user, Cattle $cattle): Response
    {
        return Gate::forUser($user)->inspect('view', $cattle);
    }

    public function view(User $user, PregnancyRecord $pregnancyRecord): Response
    {
        return Gate::forUser($user)->inspect('view', $pregnancyRecord->cattle);
    }

    public function create(User $user, Cattle $cattle): Response
    {
        return Gate::forUser($user)->inspect('update', $cattle);
    }

    public function update(User $user, PregnancyRecord $pregnancyRecord): Response
    {
        return Gate::forUser($user)->inspect('update', $pregnancyRecord->cattle);
    }
}
