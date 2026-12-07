<?php

namespace App\Http\Requests\MarketPrices;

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
 * A wrong value (typed into the URL) sends the visitor back to the empty comparison page with the error shown.
 */
class ComparePricesRequest extends FormRequest
{
    protected $redirectRoute = 'market-prices.compare';

    public function rules(): array
    {
        return [
            'item' => ['nullable', 'string', Rule::in(MarketPrice::itemCodes())],
            'mode' => ['nullable', 'string', Rule::in(MarketPriceService::COMPARISON_MODES)],
            'type' => ['nullable', 'string', Rule::in(MarketPrice::TYPES)],
        ];
    }

    public function messages(): array
    {
        return [
            'item.in' => __('Choose a product from the list.'),
            'mode.in' => __('Choose whether you want to sell or buy.'),
            'type.in' => __('Choose wholesale or retail.'),
        ];
    }

    public function attributes(): array
    {
        return ['item' => __('product'), 'mode' => __('sell or buy'), 'type' => __('price type')];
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

    /** Whether the visitor chose the type, or it is the usual one for the mode (for the form's select box). */
    public function typeChosen(): ?string
    {
        return $this->validated('type') ?: null;
    }
}
