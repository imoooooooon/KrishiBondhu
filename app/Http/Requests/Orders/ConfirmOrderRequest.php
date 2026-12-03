<?php

namespace App\Http\Requests\Orders;

use Illuminate\Foundation\Http\FormRequest;

/**
 * "Confirm order" (POST checkout.store). F5. The form sends only the review token: every term (items, quantities,
 * prices, seller) comes from the review saved on the server, never from the form.
 */
class ConfirmOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return ['review_token' => ['required', 'uuid']];
    }

    public function messages(): array
    {
        return [
            'review_token.required' => __('This review has expired. Check the order again before confirming.'),
            'review_token.uuid' => __('This review has expired. Check the order again before confirming.'),
        ];
    }
}
