<?php

namespace App\Http\Requests\MarketPrices;

use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Http\Requests\Markets\ChoosesLocation;
use App\Models\MarketPrice;
use App\Services\MarketPriceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F13: the comparison filters (route market-prices.compare). Everything is a GET query parameter, so a comparison
 * can be refreshed or shared. Anyone may compare prices: no authorize() rule.
 *
 * - item: one of the F11 products (optional: without it the page only shows the form).
 * - mode: "sell" ranks the highest price first, "buy" the cheapest first. Default: sell.
 * - type: "wholesale" or "retail". Optional: selling defaults to wholesale (a farmer selling a lot to traders),
 *   buying to retail (a household). Either can be chosen with either mode; the two are never mixed.
 * - The visitor's location (F12's fields, ChoosesLocation): lat + lng, or a typed place q. Optional.
 * - For the "after transport" column (MarketPriceService::afterTransport): quantity in the product's unit (default
 *   100 for wholesale, 10 for retail), rate = goods transport in Taka per tonne per km (default 500, wholesale only)
 *   and travel = the person's own travel cost in Taka per km (default 40). Optional. Bangla digits are accepted.
 * A wrong value (typed into the URL) sends the visitor back to the empty comparison page with the error shown.
 */
class ComparePricesRequest extends FormRequest
{
    use ChoosesLocation, NormalisesBanglaDigits;

    protected $redirectRoute = 'market-prices.compare';

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['lat', 'lng', 'quantity', 'rate', 'travel']);
    }

    public function rules(): array
    {
        return $this->locationRules() + [
            'quantity' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.MarketPriceService::COMPARISON_MAX_QUANTITY],
            'rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.MarketPriceService::COMPARISON_MAX_RATE],
            'travel' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.MarketPriceService::COMPARISON_MAX_RATE],
            'item' => ['nullable', 'string', Rule::in(MarketPrice::itemCodes())],
            'mode' => ['nullable', 'string', Rule::in(MarketPriceService::COMPARISON_MODES)],
            'type' => ['nullable', 'string', Rule::in(MarketPrice::TYPES)],
        ];
    }

    public function messages(): array
    {
        return $this->locationMessages() + [
            'item.in' => __('Choose a product from the list.'),
            'mode.in' => __('Choose whether you want to sell or buy.'),
            'type.in' => __('Choose wholesale or retail.'),
        ];
    }

    public function attributes(): array
    {
        return $this->locationAttributes() + ['item' => __('product'), 'mode' => __('sell or buy'), 'type' => __('price type'),
            'quantity' => __('quantity'), 'rate' => __('goods transport cost'), 'travel' => __('your own travel cost')];
    }

    public function item(): ?string
    {
        return $this->validated('item') ?: null;
    }

    public function mode(): string
    {
        return $this->validated('mode') ?: 'sell';
    }

    /** The chosen price type, or the usual one for the mode (sell: wholesale, buy: retail). */
    public function type(): string
    {
        return $this->validated('type') ?: ($this->mode() === 'buy' ? 'retail' : 'wholesale');
    }

    /** How much the visitor wants to sell or buy, in the product's unit (default: 100 wholesale, 10 retail). */
    public function quantity(): string
    {
        return (string) ($this->validated('quantity') ?? ($this->type() === 'retail'
            ? MarketPriceService::COMPARISON_DEFAULT_RETAIL_QUANTITY
            : MarketPriceService::COMPARISON_DEFAULT_QUANTITY));
    }

    /** The quantity the visitor typed, or null (the form then shows the default as a placeholder). */
    public function quantityTyped(): ?string
    {
        $quantity = $this->validated('quantity');

        return $quantity === null ? null : (string) $quantity;
    }

    /** Goods transport in Taka per tonne per km (default 500). Used for wholesale only. */
    public function rate(): string
    {
        return (string) ($this->validated('rate') ?? MarketPriceService::COMPARISON_DEFAULT_RATE);
    }

    /** The person's own travel cost in Taka per km (default 40). */
    public function travel(): string
    {
        return (string) ($this->validated('travel') ?? MarketPriceService::COMPARISON_DEFAULT_TRAVEL);
    }

    /** Whether the visitor chose the type, or it is the usual one for the mode (for the form's select box). */
    public function typeChosen(): ?string
    {
        return $this->validated('type') ?: null;
    }
}
