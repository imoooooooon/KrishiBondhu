<?php

namespace App\Http\Requests\WorkerBooking;

use App\Models\FarmJob;
use App\Models\JobApplication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Apply for this job" form (route jobs.applications.store). F21.
 * Leave worker_group_id empty to apply alone. For a group, it must be one of the signed-in leader's own groups;
 * that the chosen members are ACTIVE members is checked by WorkerBookingService on locked rows.
 */
class ApplyForJobRequest extends FormRequest
{
    use ValidatesWageTerms;

    public function authorize(): bool
    {
        return $this->user()->can('create', [JobApplication::class, $this->job()]);
    }

    public function rules(): array
    {
        return $this->wageRules() + [
            // exists ... where leader_id = me: a tampered id of someone else's group is rejected here.
            'worker_group_id' => ['nullable', 'integer', Rule::exists('worker_groups', 'id')->where('leader_id', $this->user()->id)],
            'member_ids' => ['nullable', 'array', 'max:1000', 'exclude_without:worker_group_id'],
            'member_ids.*' => ['integer', 'distinct'],
            'leader_works' => ['boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return $this->wageMessages() + [
            'worker_group_id.exists' => __('Choose one of the groups you lead.'),
            'member_ids.*.distinct' => __('A worker can be on the roster only once.'),
        ];
    }

    public function attributes(): array
    {
        return $this->wageAttributes() + ['note' => __('note'), 'worker_group_id' => __('group')];
    }

    public function job(): FarmJob
    {
        return $this->route('job');
    }
}
