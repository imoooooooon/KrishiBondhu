<?php

namespace App\Http\Requests\Negotiations;

use App\Http\Requests\BulkRequests\ValidatesDecimals;
use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\CropListing;
use App\Models\PriceOffer;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A reply in a negotiation (negotiations.counter / accept / reject / withdraw). F3 spec §6–7.
 * Every reply sends the thread version the page was opened with and the reply form's own token.
 * Only "counter" carries a price. Accepting NEVER takes a price or quantity from the form: the server copies the
 * saved latest proposal. Declining and withdrawing come from their confirmation box (confirm=1).
 * Whose turn it is, is checked by NegotiationService on the locked row.
 */
class RespondToPriceOfferRequest extends FormRequest
{
    use NormalisesBanglaDigits, ValidatesDecimals;

    /** Not the buyer or the seller of this thread: 404. */
    public function authorize(): Response
    {
        return Gate::inspect('respond', $this->offer());
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['unit_price']);
    }

    public function rules(): array
    {
        $rules = [
            'version' => ['required', 'integer', 'min:1'],
            'response_token' => ['required', 'uuid'],
        ];

        return $rules + match ($this->action()) {
            'counter' => ['unit_price' => ['bail', 'required', 'string', 'regex:'.self::PRICE_FORMAT, $this->positiveAtMost(CropListing::MAX_PRICE)]],
            'decline', 'withdraw' => ['confirm' => ['accepted']],
            default => [],
        };
    }

    /** counter | accept | decline | withdraw, from the route (negotiations.reject is the "decline" reply). */
    public function action(): string
    {
        return match ($this->route()->getName()) {
            'negotiations.counter' => 'counter',
            'negotiations.accept' => 'accept',
            'negotiations.withdraw' => 'withdraw',
            default => 'decline',
        };
    }

    public function offer(): PriceOffer
    {
        return $this->route('negotiation');
    }

    public function messages(): array
    {
        return [
            'unit_price.regex' => __('Enter the price as a plain number, like 35 or 35.50 (at most 2 decimal places, no commas or ৳).'),
            'confirm.accepted' => __('Confirm your choice first.'),
            'response_token.required' => __('This form has expired. Open the negotiation again.'),
            'response_token.uuid' => __('This form has expired. Open the negotiation again.'),
        ];
    }

    public function attributes(): array
    {
        return ['unit_price' => __('price per unit')];
    }
}
