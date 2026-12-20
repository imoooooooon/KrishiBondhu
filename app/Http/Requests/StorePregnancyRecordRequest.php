<?php

namespace App\Http\Requests;

use App\Models\Cattle;
use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePregnancyRecordRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('create', [PregnancyRecord::class, $this->route('cattle')]);
    }

    public function rules(): array
    {
        $cattle = $this->route('cattle');

        return [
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
                Rule::exists('insemination_records', 'id')->where('cattle_id', $cattle->getKey()),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
            'actual_calving_on' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var Cattle $cattle */
            $cattle = $this->route('cattle');

            if ($cattle->sex !== 'female') {
                $validator->errors()->add('cattle_id', __('Pregnancy records can only be added for female cattle.'));
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Early feedback only. The write service must repeat this check inside its transaction.
            if (in_array($this->input('status'), PregnancyRecord::ACTIVE_STATUSES, true)
                && $cattle->pregnancyRecords()->whereIn('status', PregnancyRecord::ACTIVE_STATUSES)->exists()) {
                $validator->errors()->add('status', __('This animal already has an active pregnancy record.'));
            }
        }];
    }
}
