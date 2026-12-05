<?php

namespace App\Http\Requests\Orders;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cancel an order (POST orders.cancel, buyer, after the confirmation box) or move it one step (PATCH farmer/seller
 * .orders.status: processing or completed). F5. Every form sends the order version its page was opened with.
 * Who may do it and whether the order's state allows it are checked by OrderService on the locked row.
 */
class ChangeOrderRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = ['version' => ['required', 'integer', 'min:1']];

        return $this->routeIs('orders.cancel')
            ? $rules + ['confirm' => ['accepted']]
            : $rules + ['status' => ['required', 'string', Rule::in([Order::STATUS_PROCESSING, Order::STATUS_COMPLETED])]];
    }

    public function messages(): array
    {
        return ['confirm.accepted' => __('Confirm your choice first.')];
    }
}
