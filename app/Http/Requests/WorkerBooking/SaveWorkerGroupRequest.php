<?php

namespace App\Http\Requests\WorkerBooking;

use App\Models\WorkerGroup;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Create or rename a worker group (routes worker.groups.store and worker.groups.update). F21. */
class SaveWorkerGroupRequest extends FormRequest
{
    /** Creating needs the worker role; renaming, being the leader (strangers get "404 Not Found"). */
    public function authorize(): Response
    {
        $group = $this->route('group');

        return $group instanceof WorkerGroup
            ? Gate::inspect('update', $group)
            : Gate::inspect('create', WorkerGroup::class);
    }

    public function rules(): array
    {
        $group = $this->route('group');

        return [
            'name' => ['required', 'string', 'max:100',
                Rule::unique('worker_groups', 'name')->where('leader_id', $this->user()->id)->ignore($group?->id)],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => __('You already lead a group with this name.')];
    }

    public function attributes(): array
    {
        return ['name' => __('group name')];
    }
}
