<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarketPrices\PriceTrendsRequest;
use App\Models\Market;
use App\Models\MarketPrice;
use App\Services\MarketPriceService;
use App\Services\PriceTrendChart;
use Illuminate\View\View;

/**
 * F14: market price trends (route market-prices.trends, public). A visitor chooses one product, one market, wholesale
 * or retail, and a period; the page shows the price saved for each day and a summary of how it changed.
 * This controller only coordinates: the filters are checked by PriceTrendsRequest and the rules (which price stands
 * for a day, the change, lowest, highest and average) live in MarketPriceService::trend(). PriceTrendChart places the
 * same prices on the chart.
 */
class PriceTrendController extends Controller
{
    public function __construct(
        private readonly MarketPriceService $prices,
        private readonly PriceTrendChart $chart,
    ) {}

    public function index(PriceTrendsRequest $request): View
    {
        $item = $request->item();
        $market = $request->market() ? Market::find($request->market()) : null;

        $trend = $item && $market ? $this->prices->trend($item, $market->id, $request->type(), $request->days()) : null;

        return view('market-prices.trends', [
            'item' => $item,
            'itemName' => $item ? MarketPrice::itemNames()[$item] : null,
            'market' => $market,
            'markets' => Market::options(),
            'marketWords' => Market::searchWords(),
            'type' => $request->type(),
            'days' => $request->days(),
            'trend' => $trend,
            'chart' => $trend ? $this->chart->build($trend, $request->days()) : null,
        ]);
    }
}
