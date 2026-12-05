<?php

namespace App\Http\Requests\WorkerBooking;

use App\Models\JobApplication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An answer on an application page (F21): accept or counter the pending offer, or end the application.
 * The farmer ends with "reject" (FarmerRespondRequest), the applicant with "withdraw" (WorkerRespondRequest).
 * offer_id is the pending offer the person saw: the service refuses the answer if it is no longer the pending one.
 */
abstract class RespondToApplicationRequest extends FormRequest
{
    use ValidatesWageTerms;

    /** "reject" for the farmer, "withdraw" for the applicant. */
    abstract protected function endAction(): string;

    public function rules(): array
    {
        return $this->wageRules('required_if:action,counter') + [
            'action' => ['required', Rule::in(['accept', 'counter', $this->endAction()])],
            'offer_id' => ['required_if:action,accept,counter', 'nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return $this->wageMessages();
    }

    public function attributes(): array
    {
        return $this->wageAttributes();
    }

    public function isEnding(): bool
    {
        return $this->validated('action') === $this->endAction();
    }

    protected function application(): JobApplication
    {
        return $this->route('application');
    }
}
