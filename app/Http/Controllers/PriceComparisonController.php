<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarketPrices\ComparePricesRequest;
use App\Models\MarketPrice;
use App\Services\MarketDistanceService;
use App\Services\MarketPriceService;
use App\Services\PlaceSearchService;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

/**
 * F13: market price comparison (route market-prices.compare, public). A visitor chooses one product, whether they
 * want to sell or buy, and wholesale or retail; the page ranks that product's latest price at each market.
 * With a location (typed, pinned on the map or the browser's), each ranked market also shows the road distance, the
 * journey time and what the deal is worth after transport, and the list is ordered most profitable first.
 * Retail for more than 20 units gets no transport figures: the page asks the visitor to compare wholesale.
 * Spec: docs/features/F13-market-price-comparison.md. This controller only coordinates: the filters are checked by
 * ComparePricesRequest, the ranking and transport rules live in MarketPriceService, and the location, distances and
 * journey times come from F12's PlaceSearchService and MarketDistanceService.
 */
class PriceComparisonController extends Controller
{
    public function __construct(
        private readonly MarketPriceService $prices,
        private readonly PlaceSearchService $places,
        private readonly MarketDistanceService $distances,
    ) {}

    public function index(ComparePricesRequest $request): View
    {
        $item = $request->item();
        $comparison = $item ? $this->prices->comparison($item, $request->type(), $request->mode()) : null;
        $location = $this->places->locate($request->placeQuery(), $request->coordinates(), $request->placeName(), nameTheArea: true);

        return view('market-prices.compare', $location + [
            'item' => $item,
            'itemName' => $item ? MarketPrice::itemNames()[$item] : null,
            'mode' => $request->mode(),
            'type' => $request->type(),
            'typeChosen' => $request->typeChosen(),
            'comparison' => $comparison,
            'quantity' => $request->quantity(),
            'quantityTyped' => $request->quantityTyped(),
            'rate' => $request->rate(),
            'travel' => $request->travel(),
            'overRetailLimit' => MarketPriceService::exceedsRetailLimit($request->type(), $request->quantity()),
            'transport' => $this->transport($request, $comparison, $location['coordinates']),
            // The place box shows the place in use; after a search that found no single place, the visitor's text.
            'placeBox' => (string) ($location['query'] !== null && ($location['choices'] !== null || $location['searchFailed'])
                ? $location['query'] : $location['placeName']),
        ]);
    }

    /**
     * Distances, journey times (leaving now) and the after-transport figures for the ranked markets, or null without
     * a location, without ranked prices, or for retail above the limit. Every ranked market is routed by road (25 per
     * routing request), so the ranking never mixes road and straight-line distances.
     *
     * @param  array{0: float, 1: float}|null  $coordinates
     * @return array{rows: list<array<string, mixed>>, order: list<int>, by_road: bool, period: string}|null
     */
    private function transport(ComparePricesRequest $request, ?array $comparison, ?array $coordinates): ?array
    {
        if ($comparison === null || $coordinates === null || $comparison['ranked']->isEmpty()
            || MarketPriceService::exceedsRetailLimit($request->type(), $request->quantity())) {
            return null;
        }

        $nearby = $this->distances->nearby($coordinates[0], $coordinates[1], CarbonImmutable::now(MarketPrice::TIMEZONE), 'distance',
            $comparison['ranked']->pluck('market_id')->unique()->values()->all(), routeAll: true);
        $routes = $nearby['rows']->keyBy(fn (array $row) => $row['market']->id)->all();

        return $this->prices->afterTransport($comparison['ranked'], $routes, $request->quantity(), $request->rate(),
            $request->travel(), $request->mode(), $request->type()) + ['by_road' => $nearby['by_road'], 'period' => $nearby['period']];
    }
}
