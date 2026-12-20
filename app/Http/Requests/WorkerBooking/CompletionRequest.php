<?php

namespace App\Http\Requests\WorkerBooking;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Report finished work (bookings.completion.store) or confirm the other side's report (bookings.completion.update), F21.
 * units_completed is needed for unit wages only; the service checks that, because it depends on the booking.
 */
class CompletionRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manage', $this->route('booking'));
    }

    public function rules(): array
    {
        return ['units_completed' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999.99']];
    }

    public function messages(): array
    {
        return ['units_completed.*' => __('Enter the number of units: more than 0, at most 99,999.99, with at most two decimal places.')];
    }

    public function units(): ?string
    {
        $units = $this->validated('units_completed');

        return $units === null ? null : (string) $units;
    }
}
