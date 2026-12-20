<?php

namespace App\Http\Requests;

use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePregnancyRecordRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('pregnancy'));
    }

    public function rules(): array
    {
        /** @var PregnancyRecord $record */
        $record = $this->route('pregnancy');

        return [
            'version' => ['required', 'integer', 'min:1'],
            'checked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CattleAge::today()],
            'status' => ['required', Rule::in([
                PregnancyRecord::STATUS_PENDING,
                PregnancyRecord::STATUS_CONFIRMED,
                PregnancyRecord::STATUS_NOT_PREGNANT,
            ])],
            'expected_calving_on' => [
                'nullable',
                'required_if:status,'.PregnancyRecord::STATUS_CONFIRMED,
                'date_format:Y-m-d',
                'after:checked_on',
            ],
            'next_check_on' => ['nullable', 'date_format:Y-m-d'],
            'insemination_record_id' => [
                'nullable',
                'integer',
                Rule::exists('insemination_records', 'id')->where('cattle_id', $record->cattle_id),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
            'actual_calving_on' => ['prohibited'],
            'cattle_id' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var PregnancyRecord $record */
            $record = $this->route('pregnancy');
            $status = $this->input('status');

            // Recheck these rules under the herd lock in the write service.
            if (! $record->isActive()) {
                $validator->errors()->add('status', __('Closed pregnancy records cannot be updated.'));

                return;
            }

            if ($status !== $record->status && ! $record->canTransitionTo($status)) {
                $validator->errors()->add('status', __('This pregnancy status change is not allowed.'));
            }
        }];
    }
}
