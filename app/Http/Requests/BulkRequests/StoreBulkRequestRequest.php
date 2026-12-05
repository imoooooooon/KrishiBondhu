<?php

namespace App\Http\Requests\BulkRequests;

use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\BulkRequest;
use App\Models\CropListing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Post a bulk request" (route bulk-requests.store, F2 spec §9). Any signed-in account may buy.
 * One crop, one quantity and unit, one delivery arrangement and area, and the date it is needed by,
 * which is also the last day farmers can send offers (Bangladesh calendar, inclusive).
 */
class StoreBulkRequestRequest extends FormRequest
{
    use NormalisesBanglaDigits, ValidatesDecimals;

    public function authorize(): bool
    {
        return $this->user()->can('create', BulkRequest::class);
    }

    /** A buyer may type Bangla digits (৫০০, ৪২.৫০). Turn them into 0–9 first. Nothing else is changed. */
    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['quantity', 'target_price', 'needed_by']);
    }

    public function rules(): array
    {
        $today = CropListing::today();
        $latest = Carbon::parse($today)->addDays(BulkRequest::MAX_DAYS_AHEAD)->toDateString();

        return [
            'submission_token' => ['required', 'uuid'],
            'crop_name' => ['required', 'string', 'min:2', 'max:100'],
            'quantity' => ['bail', 'required', 'string', 'regex:'.self::QUANTITY_FORMAT, $this->positiveAtMost(CropListing::MAX_QUANTITY)],
            'unit_code' => ['required', 'string', Rule::in(CropListing::UNITS)],
            'wanted_grade' => ['nullable', 'string', Rule::in(BulkRequest::WANTED_GRADES)],
            'target_price' => ['bail', 'nullable', 'string', 'regex:'.self::PRICE_FORMAT, $this->positiveAtMost(CropListing::MAX_PRICE)],
            'public_area' => ['required', 'string', 'min:2', 'max:120'],
            'delivery_method' => ['required', 'string', Rule::in(CropListing::DELIVERY_METHODS)],
            'needed_by' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.$latest],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $quantity = $this->input('quantity');
                if ($this->input('unit_code') === 'piece' && is_string($quantity) && ! $validator->errors()->has('quantity')
                    && ! $this->isWholeNumber($quantity)) {
                    $validator->errors()->add('quantity', __('Pieces are counted in whole numbers. Remove the decimal part.'));
                }
            },
        ];
    }

    /** The request fields to save. Only keys from rules(), so buyer_id, status or version can never be sent in. */
    public function requestData(): array
    {
        return $this->safe()->only([
            'crop_name', 'quantity', 'unit_code', 'wanted_grade', 'target_price',
            'public_area', 'delivery_method', 'needed_by', 'notes',
        ]) + ['wanted_grade' => null, 'target_price' => null, 'notes' => null];
    }

    public function messages(): array
    {
        return [
            'quantity.regex' => __('Enter the quantity as a plain number, like 500 or 12.5 (at most 3 decimal places, no commas).'),
            'target_price.regex' => __('Enter the price as a plain number, like 40 or 42.50 (at most 2 decimal places, no commas or ৳).'),
            'needed_by.date_format' => __('Choose a valid date.'),
            'needed_by.after_or_equal' => __('The date cannot be in the past.'),
            'needed_by.before_or_equal' => __('Choose a date within the next year.'),
            'submission_token.required' => __('This form has expired. Open “Post a bulk request” again.'),
            'submission_token.uuid' => __('This form has expired. Open “Post a bulk request” again.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'crop_name' => __('crop name'),
            'quantity' => __('quantity'),
            'unit_code' => __('unit'),
            'wanted_grade' => __('quality'),
            'target_price' => __('target price'),
            'public_area' => __('delivery area'),
            'delivery_method' => __('delivery arrangement'),
            'needed_by' => __('needed-by date'),
            'notes' => __('notes'),
        ];
    }
}
