<?php

namespace App\Http\Requests\SpecialProducts;

use App\Models\SpecialProduct;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * "Correct a special product" (route contributor.special-products.update, PATCH). Everything except the market and
 * the day can be corrected; a wrong market or day is fixed by withdrawing it and recording it again. "version" is the
 * number the page was opened with, so a change from an old tab is refused (409).
 */
class UpdateSpecialProductRequest extends StoreSpecialProductRequest
{
    public function authorize(): bool|Response
    {
        return Gate::inspect('update', $this->special());
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['unit_price']);
    }

    public function rules(): array
    {
        return $this->contentRules() + [
            'version' => ['required', 'integer', 'min:1'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    /** A correction is not a new special product. */
    protected function countsTowardsDailyLimit(): bool
    {
        return false;
    }

    public function specialData(): array
    {
        return $this->safe()->only(['title', 'product_name', 'item_code', 'unit_price', 'unit', 'story'])
            + ['item_code' => null, 'story' => null];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function removePhoto(): bool
    {
        return (bool) $this->validated('remove_photo');
    }

    public function special(): SpecialProduct
    {
        return $this->route('special');
    }
}
