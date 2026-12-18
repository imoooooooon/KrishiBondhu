<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarketPrices\SearchMarketPricesRequest;
use App\Models\Market;
use App\Models\Role;
use App\Models\SpecialProduct;
use App\Services\MarketPriceService;
use Illuminate\View\View;

/**
 * F11: the public market price page (market-prices.index). Anyone may read prices; contributors' names are never shown.
 * The price rules (latest, yesterday, tomorrow's estimate, change) live in MarketPriceService.
 * Breaking special products (issue #71) are shown above the prices.
 * F13 (PriceComparisonController) and F14 (PriceTrendController) are separate pages.
 */
class MarketPriceController extends Controller
{
    public function __construct(private readonly MarketPriceService $prices) {}

    public function index(SearchMarketPricesRequest $request): View
    {
        $filters = $request->filters();

        // The recent entries only make sense for one product at one market.
        $recent = isset($filters['item'], $filters['market'])
            ? $this->prices->recent($filters['market'], $filters['item'])
            : null;

        return view('market-prices.index', [
            'board' => $this->prices->board($filters),
            'filters' => $filters,
            'recent' => $recent,
            'markets' => Market::options(),
            'marketWords' => Market::searchWords(),
            'recentMarket' => isset($filters['market']) ? Market::find($filters['market']) : null,
            // Breaking special products (issue #71), only the chosen market's when one is chosen.
            'specials' => SpecialProduct::breaking()
                ->when(isset($filters['market']), fn ($query) => $query->atMarket($filters['market']))
                ->with('market')->limit(SpecialProduct::SHOWN_LIMIT)->get(),
            'isContributor' => (bool) $request->user()?->hasRole(Role::PRICE_CONTRIBUTOR),
        ]);
    }
}
