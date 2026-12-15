<?php

namespace App\Http\Requests\Complaints;

use App\Models\Complaint;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * An administrator's update (route admin.complaints.update): a new status and/or a response the complainant will read.
 * version = the complaint version the form was opened at (stale forms are refused in ComplaintService).
 * Which status may follow which is checked in ComplaintService, on the locked row.
 */
class RespondToComplaintRequest extends FormRequest
{
    /** Administrators without a conflict of interest only; others get 404 (or 403 when they are involved). */
    public function authorize(): Response
    {
        return Gate::inspect('handle', $this->route('complaint'));
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', Rule::in([Complaint::STATUS_UNDER_REVIEW, Complaint::STATUS_RESOLVED])],
            'response' => ['nullable', 'string', 'max:'.Complaint::TEXT_MAX, 'required_if:status,'.Complaint::STATUS_RESOLVED],
        ];
    }

    public function messages(): array
    {
        return [
            'version.*' => __('This form has expired. Open the complaint again.'),
            'response.required_if' => __('Explain the outcome to the complainant before marking the complaint resolved.'),
        ];
    }

    public function attributes(): array
    {
        return ['status' => __('status'), 'response' => __('response')];
    }
}
