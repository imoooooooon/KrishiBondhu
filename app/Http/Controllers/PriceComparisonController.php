<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarketPrices\ComparePricesRequest;
use App\Models\MarketPrice;
use App\Services\MarketPriceService;
use Illuminate\View\View;

/**
 * F13: market price comparison (route market-prices.compare, public). A visitor chooses one product, whether they
 * want to sell or buy, and wholesale or retail; the page ranks that product's latest price at each market.
 * Spec: docs/features/F13-market-price-comparison.md. This controller only coordinates: the filters are checked by
 * ComparePricesRequest and the ranking rules live in MarketPriceService::comparison().
 */
class PriceComparisonController extends Controller
{
    public function __construct(private readonly MarketPriceService $prices) {}

    public function index(ComparePricesRequest $request): View
    {
        $item = $request->item();

        return view('market-prices.compare', [
            'item' => $item,
            'itemName' => $item ? MarketPrice::itemNames()[$item] : null,
            'mode' => $request->mode(),
            'type' => $request->type(),
            'typeChosen' => $request->typeChosen(),
            'comparison' => $item ? $this->prices->comparison($item, $request->type(), $request->mode()) : null,
        ]);
    }
}
