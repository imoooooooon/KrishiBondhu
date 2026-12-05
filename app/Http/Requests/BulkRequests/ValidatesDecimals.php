<?php

namespace App\Http\Requests\BulkRequests;

use Brick\Math\BigDecimal;
use Closure;

/**
 * Exact decimal checks for quantities and taka amounts (brick/math, shipped with Laravel).
 * Money is never turned into a float. Same formats as the F1 crop listing form.
 */
trait ValidatesDecimals
{
    /** Plain decimal: digits, optionally a point and up to 3 decimals. No commas, signs, spaces, "e" or ৳. */
    protected const QUANTITY_FORMAT = '/^\d{1,7}(\.\d{1,3})?\z/';

    protected const PRICE_FORMAT = '/^\d{1,7}(\.\d{1,2})?\z/';

    protected function positiveAtMost(string $max): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($max) {
            $number = BigDecimal::of($value);
            if ($number->isLessThanOrEqualTo(0)) {
                $fail(__('The :attribute must be more than zero.'));
            } elseif ($number->isGreaterThan($max)) {
                $fail(__('The :attribute cannot be more than :max.', ['max' => number_format((int) $max)]));
            }
        };
    }

    /** "40" and "40.000" are whole numbers; "2.5" is not. The format must already be checked. */
    protected function isWholeNumber(string $value): bool
    {
        return BigDecimal::of($value)->strippedOfTrailingZeros()->getScale() === 0;
    }
}
