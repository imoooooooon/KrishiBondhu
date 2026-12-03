<?php

namespace App\Http\Requests\CropListings;

use App\Models\CropListing;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Route farmer.listings.update (PATCH). One route, three operations chosen by the hidden "operation" field:
 *  - save:      the edit form (same rules as "add", photos optional because existing ones can be kept);
 *  - publish:   show the listing to buyers again (the service re-checks the stored listing);
 *  - unpublish: hide it from buyers.
 * Every operation sends "version", the number the page was opened with, to detect stale tabs.
 */
class UpdateCropListingRequest extends StoreCropListingRequest
{
    public const OPERATIONS = ['save', 'publish', 'unpublish'];

    /** Owner only: a non-farmer gets 403, another farmer 404 (CropListingPolicy::update). Runs before validation. */
    public function authorize(): bool|Response
    {
        return Gate::inspect('update', $this->listing());
    }

    public function rules(): array
    {
        $rules = [
            'operation' => ['required', 'string', Rule::in(self::OPERATIONS)],
            'version' => ['required', 'integer', 'min:1'],
        ];

        if ($this->input('operation') !== 'save') {
            return $rules; // publish / unpublish accept nothing else
        }

        // F5: orders can sell a lot down to 0 ("sold out"), so an edit may keep or set 0. A new listing still needs more.
        $content = $this->contentRules();
        $content['quantity'] = ['bail', 'required', 'string', 'regex:/^\d{1,7}(\.\d{1,3})?\z/', function (string $attribute, mixed $value, \Closure $fail) {
            if (BigDecimal::of($value)->isGreaterThan(CropListing::MAX_QUANTITY)) {
                $fail(__('The :attribute cannot be more than :max.', ['max' => number_format((int) CropListing::MAX_QUANTITY)]));
            }
        }];

        return $rules + $content + [
            'photos' => ['nullable', 'array', 'max:'.CropListing::MAX_PHOTOS],
            'photos.*' => $this->photoRules(),
            'remove_photo_ids' => ['nullable', 'array', 'max:'.CropListing::MAX_PHOTOS],
            'remove_photo_ids.*' => ['integer', 'distinct'],
        ];
    }

    public function after(): array
    {
        if ($this->input('operation') !== 'save') {
            return [];
        }

        return [
            ...parent::after(),
            // Early, friendly count check. CropListingService checks again under the row lock, which is the real guarantee.
            function (Validator $validator) {
                $current = $this->listing()->photos()->pluck('id')->all();
                $removing = array_intersect($current, array_map('intval', (array) $this->input('remove_photo_ids', [])));
                $final = count($current) - count($removing) + count($this->uploads());
                if ($final < CropListing::MIN_PHOTOS) {
                    $validator->errors()->add('photos', __('Keep at least one photo, or add a new one.'));
                } elseif ($final > CropListing::MAX_PHOTOS) {
                    $validator->errors()->add('photos', __('A listing can have at most :max photos. Remove some before adding more.', ['max' => CropListing::MAX_PHOTOS]));
                }
            },
            // F3: an older form without the bulk section keeps the saved bulk settings, so a new price must not
            // fall below the saved private minimum (nothing is lowered silently; the owner decides).
            function (Validator $validator) {
                $floor = $this->listing()->bulk_min_unit_price;
                $price = $this->input('price_per_unit');
                if (! $this->filled('bulk_settings') && $floor !== null && ! $validator->errors()->has('price_per_unit')
                    && is_string($price) && preg_match('/^\d{1,7}(\.\d{1,2})?\z/', $price)
                    && BigDecimal::of($price)->isLessThan((string) $floor)) {
                    $validator->errors()->add('price_per_unit', __('This price is below your lowest bulk price. Lower your lowest bulk price too, or turn off bulk offers.'));
                }
            },
        ];
    }

    public function operation(): string
    {
        return $this->validated('operation');
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    /** @return list<int> */
    public function removePhotoIds(): array
    {
        return array_values(array_map('intval', $this->validated('remove_photo_ids') ?? []));
    }

    /** The listing from the URL (/farmer/listings/{listing}). */
    public function listing(): CropListing
    {
        return $this->route('listing');
    }
}
