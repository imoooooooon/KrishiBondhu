<?php

namespace App\Http\Requests\MarketPrices;

use App\Models\MarketPrice;
use App\Services\MarketPriceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F14: the price trend filters (route market-prices.trends). Everything is a GET query parameter, so a trend can be
 * refreshed or shared, e.g. /market-prices/trends?item=potato&market=1&type=wholesale&days=30.
 * Anyone may read prices: no authorize() rule.
 *
 * - item and market: one product at one market. Both are needed for a trend; without them the page shows the form.
 * - type: "wholesale" (the default) or "retail". One at a time: the two are never mixed.
 * - days: the period, one of MarketPriceService::TREND_PERIODS (default 30).
 * A wrong value (typed into the URL) sends the visitor back to the empty trends page with the error shown.
 */
class PriceTrendsRequest extends FormRequest
{
    protected $redirectRoute = 'market-prices.trends';

    public function rules(): array
    {
        return [
            'item' => ['nullable', 'string', Rule::in(MarketPrice::itemCodes())],
            'market' => ['nullable', 'integer', Rule::exists('markets', 'id')],
            'type' => ['nullable', 'string', Rule::in(MarketPrice::TYPES)],
            'days' => ['nullable', 'integer', Rule::in(MarketPriceService::TREND_PERIODS)],
        ];
    }

    public function messages(): array
    {
        return [
            'item.in' => __('Choose a product from the list.'),
            'market.integer' => __('Choose a market from the list.'),
            'market.exists' => __('Choose a market from the list.'),
            'type.in' => __('Choose wholesale or retail.'),
            'days.integer' => __('Choose a period from the list.'),
            'days.in' => __('Choose a period from the list.'),
        ];
    }

    public function attributes(): array
    {
        return ['item' => __('product'), 'market' => __('market'), 'type' => __('price type'), 'days' => __('period')];
    }

    public function item(): ?string
    {
        return $this->validated('item') ?: null;
    }

    public function market(): ?int
    {
        return $this->validated('market') ? (int) $this->validated('market') : null;
    }

    public function type(): string
    {
        return $this->validated('type') ?: 'wholesale';
    }

    public function days(): int
    {
        return (int) ($this->validated('days') ?: MarketPriceService::TREND_DEFAULT_DAYS);
    }
}
