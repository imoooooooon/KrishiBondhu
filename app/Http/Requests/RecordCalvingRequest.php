<?php

namespace App\Http\Requests;

use App\Models\PregnancyRecord;
use App\Services\CattleAge;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class RecordCalvingRequest extends FormRequest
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
            'actual_calving_on' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:'.CattleAge::today(),
                'after_or_equal:'.$record->checked_on->toDateString(),
            ],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var PregnancyRecord $record */
            $record = $this->route('pregnancy');

            // Early feedback only; the write service must recheck the locked record.
            if (! $record->canTransitionTo(PregnancyRecord::STATUS_CALVED)) {
                $validator->errors()->add('actual_calving_on', __('Only a confirmed pregnancy can be recorded as calved.'));
            }
        }];
    }
}
