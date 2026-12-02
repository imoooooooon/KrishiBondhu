<?php

namespace App\Http\Requests\BulkRequests;

use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\BulkRequest;
use App\Models\CropListing;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * "Send offer" on a bulk request (route bulk-requests.bids.store, F2 spec §9). Farmer role, not the buyer.
 * The farmer chooses one of their lots, a price per requested unit and the earliest supply date.
 * Quantity, unit and delivery are NOT form fields: they come from the request on the server.
 * Whether the lot really is theirs and can fill the request is checked by BulkRequestService under a row lock.
 */
class StoreBidRequest extends FormRequest
{
    use NormalisesBanglaDigits, ValidatesDecimals;

    /** Not a farmer or your own request: 403. A request you may not see: 404. Runs before validation. */
    public function authorize(): Response
    {
        return Gate::inspect('bid', $this->bulkRequest());
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['unit_price', 'available_on']);
    }

    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid'],
            'crop_listing_id' => ['required', 'integer'],
            'unit_price' => ['bail', 'required', 'string', 'regex:'.self::PRICE_FORMAT, $this->positiveAtMost(CropListing::MAX_PRICE)],
            // Between today and the request's needed-by date, both included (Bangladesh calendar).
            'available_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.CropListing::today(),
                'before_or_equal:'.$this->bulkRequest()->needed_by->toDateString()],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array{crop_listing_id: int, unit_price: string, available_on: string, note: ?string} */
    public function bidData(): array
    {
        return [
            'crop_listing_id' => (int) $this->validated('crop_listing_id'),
            'unit_price' => $this->validated('unit_price'),
            'available_on' => $this->validated('available_on'),
            'note' => $this->validated('note'),
        ];
    }

    public function bulkRequest(): BulkRequest
    {
        return $this->route('bulkRequest');
    }

    public function messages(): array
    {
        return [
            'crop_listing_id.required' => __('Choose the crop lot you are offering.'),
            'unit_price.regex' => __('Enter the price as a plain number, like 40 or 42.50 (at most 2 decimal places, no commas or ৳).'),
            'available_on.date_format' => __('Choose a valid date.'),
            'available_on.after_or_equal' => __('The date cannot be in the past.'),
            'available_on.before_or_equal' => __('The crop must be available by the buyer’s needed-by date.'),
            'submission_token.required' => __('This form has expired. Open the request again.'),
            'submission_token.uuid' => __('This form has expired. Open the request again.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'crop_listing_id' => __('crop lot'),
            'unit_price' => __('price per unit'),
            'available_on' => __('available from'),
            'note' => __('note'),
        ];
    }
}
