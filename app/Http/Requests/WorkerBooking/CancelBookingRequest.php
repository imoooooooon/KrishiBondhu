<?php

namespace App\Http\Requests\WorkerBooking;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Cancel a booking (route bookings.cancel, F21). The other side reads the reason, so it is required. */
class CancelBookingRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manage', $this->route('booking'));
    }

    public function rules(): array
    {
        return ['cancel_reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    public function messages(): array
    {
        return ['cancel_reason.*' => __('Write the reason in 5 to 500 characters. The other side will read it.')];
    }
}
