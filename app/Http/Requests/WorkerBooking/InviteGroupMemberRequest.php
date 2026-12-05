<?php

namespace App\Http\Requests\WorkerBooking;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** The leader invites a worker by mobile number (route worker.groups.members.store). F21. */
class InviteGroupMemberRequest extends FormRequest
{
    /** Leader only. The policy's own answer, so a stranger gets "404 Not Found". */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('group'));
    }

    public function rules(): array
    {
        return ['phone' => ['required', 'string', 'max:20']];
    }

    public function attributes(): array
    {
        return ['phone' => __('mobile number')];
    }
}
