<?php

namespace App\Http\Requests\Orders;

use App\Http\Requests\BulkRequests\ValidatesDecimals;
use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * "Add to cart" on a crop page or farm-supply page (cart.items.store). F5. Any signed-in account can buy (IA §2).
 * Only formats here; the item's own rules (whole units, stock, visibility, not your own) are checked by CartService.
 */
class AddToCartRequest extends FormRequest
{
    use NormalisesBanglaDigits, ValidatesDecimals;

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['cart_quantity']);
    }

    public function rules(): array
    {
        return [
            'item_type' => ['required', 'string', Rule::in(['crop', 'supply'])],
            'item_id' => ['required', 'integer', 'min:1'],
            // Named cart_quantity: the same page also has the bulk offer form's "quantity" box.
            'cart_quantity' => ['bail', 'required', 'string', 'regex:'.self::QUANTITY_FORMAT, $this->positiveAtMost(CropListing::MAX_QUANTITY)],
            'cart_token' => ['required', 'uuid'],
        ];
    }

    /** The published item, or 404 (hidden and removed items cannot be bought). */
    public function item(): CropListing|AgriculturalProduct
    {
        $class = $this->validated('item_type') === 'crop' ? CropListing::class : AgriculturalProduct::class;

        return $class::query()->published()->findOrFail((int) $this->validated('item_id'));
    }

    public function messages(): array
    {
        return [
            'cart_quantity.regex' => __('Enter the quantity as a plain number, like 2.5 or 10 (at most 3 decimal places, no commas).'),
            'cart_token.required' => __('This form has expired. Open the item again.'),
            'cart_token.uuid' => __('This form has expired. Open the item again.'),
        ];
    }

    public function attributes(): array
    {
        return ['cart_quantity' => __('quantity')];
    }
}
