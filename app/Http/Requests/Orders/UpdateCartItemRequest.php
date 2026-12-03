<?php

namespace App\Http\Requests\Orders;

use App\Http\Requests\BulkRequests\ValidatesDecimals;
use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\CropListing;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Change a cart line's quantity (PATCH cart.items.update) or remove it (DELETE cart.items.destroy). F5.
 * The quantity is the new total (not "add this much"), so sending it twice changes nothing. Every form sends the cart
 * version it was opened with. Ownership is checked by CartService (someone else's line is 404).
 */
class UpdateCartItemRequest extends FormRequest
{
    use NormalisesBanglaDigits, ValidatesDecimals;

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['quantity']);
    }

    public function rules(): array
    {
        $rules = ['cart_version' => ['required', 'integer', 'min:1']];

        return $this->isMethod('DELETE') ? $rules : $rules + [
            'quantity' => ['bail', 'required', 'string', 'regex:'.self::QUANTITY_FORMAT, $this->positiveAtMost(CropListing::MAX_QUANTITY)],
        ];
    }

    public function messages(): array
    {
        return ['quantity.regex' => __('Enter the quantity as a plain number, like 2.5 or 10 (at most 3 decimal places, no commas).')];
    }

    public function attributes(): array
    {
        return ['quantity' => __('quantity')];
    }
}
