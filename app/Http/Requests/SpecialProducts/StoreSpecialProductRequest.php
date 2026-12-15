<?php

namespace App\Http\Requests\SpecialProducts;

use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\MarketPrice;
use App\Models\SpecialProduct;
use App\Services\CropListingPhotoService;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Record a special product" (route contributor.special-products.store). UpdateSpecialProductRequest reuses the
 * content rules. Limits are constants on SpecialProduct; the migration repeats them as CHECK constraints.
 *
 * - Seen today or yesterday (Bangladesh calendar): this is news, not history.
 * - Price per unit (kg, piece, litre, dozen), more than zero and at most 10 crore taka, compared exactly.
 * - At most SpecialProduct::DAILY_LIMIT per contributor per day.
 * - The photo is optional, with the same limits as F1 and F25 photos.
 */
class StoreSpecialProductRequest extends FormRequest
{
    use NormalisesBanglaDigits;

    /** Plain decimal: up to 9 digits, optionally a point and up to 2 decimals. No commas, signs or ৳. */
    protected const PRICE_FORMAT = '/^\d{1,9}(\.\d{1,2})?\z/';

    public function authorize(): bool|Response
    {
        return $this->user()->can('create', SpecialProduct::class);
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['unit_price', 'seen_on']);
    }

    public function rules(): array
    {
        return $this->contentRules() + [
            'market_id' => ['required', 'integer', Rule::exists('markets', 'id')],
            'seen_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.SpecialProduct::yesterday(), 'before_or_equal:'.MarketPrice::today()],
            'submission_token' => ['required', 'uuid'],
        ];
    }

    /** The fields shared by "record" and "correct". */
    protected function contentRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:80'],
            'product_name' => ['required', 'string', 'min:2', 'max:60'],
            'item_code' => ['nullable', 'string', Rule::in(MarketPrice::itemCodes())],
            'unit_price' => ['bail', 'required', 'string', 'regex:'.self::PRICE_FORMAT, $this->positiveAtMost(SpecialProduct::MAX_PRICE)],
            'unit' => ['required', 'string', Rule::in(SpecialProduct::UNITS)],
            'story' => ['nullable', 'string', 'max:300'],
            'photo' => ['nullable', 'bail', 'file', 'max:'.CropListingPhotoService::MAX_KILOBYTES,
                'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png',
                'dimensions:max_width='.CropListingPhotoService::MAX_SIDE.',max_height='.CropListingPhotoService::MAX_SIDE],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->countsTowardsDailyLimit() && SpecialProduct::recordedTodayBy($this->user()) >= SpecialProduct::DAILY_LIMIT) {
                    $validator->errors()->add('title', __('You have recorded :max special products today. That is the most for one day: please record more tomorrow.', [
                        'max' => SpecialProduct::DAILY_LIMIT,
                    ]));
                }

                // Refuse a photo with too many pixels before any decoding work starts.
                $photo = $this->photo();
                $size = $photo && $photo->isValid() && ! $validator->errors()->has('photo') ? @getimagesize($photo->getRealPath()) : false;
                if ($size && $size[0] * $size[1] > CropListingPhotoService::MAX_PIXELS) {
                    $validator->errors()->add('photo', __('This photo is too large in pixels. Use a photo of at most 6000 pixels on each side and 12 megapixels.'));
                }
            },
        ];
    }

    /** A repeated submission of the same form is not a new special product, so it does not count. */
    protected function countsTowardsDailyLimit(): bool
    {
        return ! SpecialProduct::withTrashed()->recordedBy($this->user())
            ->where('submission_token', (string) $this->input('submission_token'))->exists();
    }

    /** The fields to save. Only keys from rules(), so contributor_id, version or photo paths can never be sent in. */
    public function specialData(): array
    {
        return $this->safe()->only(['market_id', 'title', 'product_name', 'item_code', 'unit_price', 'unit', 'seen_on', 'story'])
            + ['item_code' => null, 'story' => null];
    }

    public function photo(): ?UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : null;
    }

    /** What the contributor typed, to show back on the "changed elsewhere" page. */
    public function submittedText(): array
    {
        return $this->only(['title', 'product_name', 'unit_price', 'unit', 'story']);
    }

    /** Exact decimal comparison (brick/math): money is never converted to a float. */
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

    public function messages(): array
    {
        return [
            'unit_price.regex' => __('Enter the price as a plain number, like 5000 or 5000.50 (at most 2 decimal places, no commas or ৳).'),
            'seen_on.after_or_equal' => __('A special product is news: record it on the day you saw it or the day after.'),
            'seen_on.before_or_equal' => __('The day you saw it cannot be in the future.'),
            'seen_on.date_format' => __('Choose a valid date.'),
            'market_id.exists' => __('Choose a market from the list.'),
            'submission_token.required' => __('This form has expired. Open “Record a special product” again.'),
            'submission_token.uuid' => __('This form has expired. Open “Record a special product” again.'),
            'photo.uploaded' => __('The photo did not finish uploading, probably because it is too large for the server. Choose a smaller photo (5 MB or less).'),
            'photo.file' => __('The photo did not finish uploading, probably because it is too large for the server. Choose a smaller photo (5 MB or less).'),
            'photo.max' => __('The photo is larger than 5 MB. Choose a smaller photo.'),
            'photo.mimes' => __('This file is not a JPG or PNG photo. Export it as JPG or PNG and try again.'),
            'photo.mimetypes' => __('This file is not a JPG or PNG photo. Export it as JPG or PNG and try again.'),
            'photo.dimensions' => __('This photo is too large in pixels. Use a photo of at most 6000 pixels on each side and 12 megapixels.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'market_id' => __('market'),
            'title' => __('headline'),
            'product_name' => __('product'),
            'item_code' => __('product in the price list'),
            'unit_price' => __('price per unit'),
            'unit' => __('unit'),
            'seen_on' => __('day you saw it'),
            'story' => __('story'),
            'photo' => __('photo'),
        ];
    }
}
