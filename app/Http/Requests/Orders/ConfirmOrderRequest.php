<?php

namespace App\Http\Requests\Orders;

use App\Http\Controllers\CheckoutController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * "Confirm order" (POST checkout.store). F5. Every term (items, quantities, prices, seller, delivery) comes from the
 * review saved on the server, never from the form. The form sends the review token and, when somebody delivers to the
 * buyer, the address (F4). The address is private, so it is sent here and never in the page link.
 */
class ConfirmOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('delivery_address'))) {
            $this->merge(['delivery_address' => Str::squish($this->input('delivery_address'))]);
        }
    }

    public function rules(): array
    {
        return [
            'review_token' => ['required', 'uuid'],
            'delivery_address' => [Rule::requiredIf(fn () => (bool) ($this->review()['quote']['needs_district'] ?? false)), 'nullable', 'string', 'min:10', 'max:200'],
        ];
    }

    /** The buyer's saved review, or null when it expired or was already used. */
    public function review(): ?array
    {
        $token = $this->input('review_token');

        return is_string($token) ? ($this->session()->get(CheckoutController::SESSION_KEY, [])[$token] ?? null) : null;
    }

    public function messages(): array
    {
        $address = __('Write the full address for the delivery, 10 to 200 characters.');

        return [
            'review_token.required' => __('This review has expired. Check the order again before confirming.'),
            'review_token.uuid' => __('This review has expired. Check the order again before confirming.'),
            'delivery_address.required' => $address,
            'delivery_address.string' => $address,
            'delivery_address.min' => $address,
            'delivery_address.max' => $address,
        ];
    }

    /** Back to the address field, which is at the bottom of the review page. */
    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().($this->validator->errors()->has('delivery_address') ? '#confirm' : '');
    }
}
