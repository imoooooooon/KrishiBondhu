<?php

namespace App\Http\Requests\Negotiations;

use App\Http\Requests\BulkRequests\ValidatesDecimals;
use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\PriceOffer;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * "Send bulk offer" on a public crop page (marketplace.offers.store) or farm-supply page (shop.offers.store). F3.
 * Checks who is asking (PriceOfferPolicy::open) and the number FORMATS only. Whether the quantity and price are
 * inside the item's limits is decided by NegotiationService on the locked item row, because the limits can change
 * between this check and the save, and because the private minimum must only be compared in one place.
 */
class OpenPriceOfferRequest extends FormRequest
{
    use NormalisesBanglaDigits, ValidatesDecimals;

    /** Own item: 403. Hidden, removed or unknown item: 404 (the route binding already excludes removed ones). */
    public function authorize(): Response
    {
        return Gate::inspect('open', [PriceOffer::class, $this->item()]);
    }

    /** Bangla digits typed into the boxes (১০০, ৩৫.৫০) become 0–9. Commas, ৳ or signs are rejected, not stripped. */
    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['quantity', 'unit_price']);
    }

    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid'],
            'quantity' => ['bail', 'required', 'string', 'regex:'.self::QUANTITY_FORMAT, $this->positiveAtMost(CropListing::MAX_QUANTITY)],
            'unit_price' => ['bail', 'required', 'string', 'regex:'.self::PRICE_FORMAT, $this->positiveAtMost(CropListing::MAX_PRICE)],
        ];
    }

    /** The crop listing or product from the URL. */
    public function item(): CropListing|AgriculturalProduct
    {
        return $this->route('listing') ?? $this->route('product');
    }

    public function messages(): array
    {
        return [
            'quantity.regex' => __('Enter the quantity as a plain number, like 100 or 12.5 (at most 3 decimal places, no commas).'),
            'unit_price.regex' => __('Enter the price as a plain number, like 35 or 35.50 (at most 2 decimal places, no commas or ৳).'),
            'submission_token.required' => __('This form has expired. Open the item again.'),
            'submission_token.uuid' => __('This form has expired. Open the item again.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'quantity' => __('quantity'),
            'unit_price' => __('price per unit'),
        ];
    }
}
