<?php

namespace App\Http\Requests\CropListings;

use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\CropListing;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The search filters on the public marketplace (route marketplace.index, F2 spec §8–9). They arrive in the URL
 * (GET), e.g. /marketplace?q=potato&area=Bogura&quality=sorted&unit=kg&max_price=45, so a search works without
 * JavaScript and can be refreshed or shared. Anyone may search, so there is no authorize() rule.
 *
 * Price bounds are taka per ONE unit, so they need a unit: ৳45 per kg and ৳45 per tonne are very different.
 *
 * A wrong filter does NOT redirect: the page is shown again with the error next to the field and no results,
 * so an unfiltered list is never presented as if it matched (spec §16).
 */
class SearchCropsRequest extends FormRequest
{
    use NormalisesBanglaDigits;

    private const PRICE_FORMAT = '/^\d{1,7}(\.\d{1,2})?\z/';

    private ?ValidatorContract $failedValidator = null;

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['min_price', 'max_price']);
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'area' => ['nullable', 'string', 'max:120'],
            'quality' => ['nullable', 'string', Rule::in(CropListing::QUALITY_GRADES)],
            'unit' => ['nullable', 'string', Rule::in(CropListing::UNITS)],
            'min_price' => ['nullable', 'string', 'regex:'.self::PRICE_FORMAT],
            'max_price' => ['nullable', 'string', 'regex:'.self::PRICE_FORMAT],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $min = $this->input('min_price');
                $max = $this->input('max_price');
                $hasBound = filled($min) || filled($max);

                if ($hasBound && blank($this->input('unit'))) {
                    $validator->errors()->add('unit', __('Choose a unit to filter by price. A price per kg and a price per tonne are different.'));
                }

                if ($validator->errors()->hasAny(['min_price', 'max_price'])) {
                    return;
                }
                foreach (['min_price' => $min, 'max_price' => $max] as $key => $value) {
                    if (filled($value) && BigDecimal::of($value)->isGreaterThan(CropListing::MAX_PRICE)) {
                        $validator->errors()->add($key, __('The price cannot be more than :max.', ['max' => number_format((int) CropListing::MAX_PRICE)]));
                    }
                }
                if (filled($min) && filled($max) && BigDecimal::of($min)->isGreaterThan($max)) {
                    $validator->errors()->add('max_price', __('The highest price must be at least the lowest price.'));
                }
            },
        ];
    }

    /** Keep the page instead of redirecting: the controller shows the errors and no results. */
    protected function failedValidation(ValidatorContract $validator): void
    {
        $this->failedValidator = $validator;
    }

    public function failedValidator(): ?ValidatorContract
    {
        return $this->failedValidator;
    }

    /** @return array{q?: string, area?: string, quality?: string, unit?: string, min_price?: string, max_price?: string} the filters in use */
    public function filters(): array
    {
        if ($this->failedValidator) {
            return [];
        }

        return array_filter($this->validated(), fn ($value) => $value !== null && $value !== '');
    }

    /** What the visitor typed, to show back in the form when a filter was wrong. Only the known filter keys. */
    public function submittedFilters(): array
    {
        return array_filter($this->only(array_keys($this->rules())), fn ($value) => is_string($value) && $value !== '');
    }

    public function messages(): array
    {
        return [
            'min_price.regex' => __('Enter the price as a plain number, like 40 or 42.50 (no commas or ৳).'),
            'max_price.regex' => __('Enter the price as a plain number, like 40 or 42.50 (no commas or ৳).'),
            'quality.in' => __('Choose a quality from the list.'),
            'unit.in' => __('Choose a unit from the list.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'q' => __('crop name'),
            'area' => __('area'),
            'quality' => __('quality'),
            'unit' => __('unit'),
            'min_price' => __('lowest price'),
            'max_price' => __('highest price'),
        ];
    }
}
