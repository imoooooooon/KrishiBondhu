<?php

namespace App\Http\Controllers;

use App\Http\Requests\Markets\NearbyMarketsRequest;
use App\Models\Market;
use App\Models\MarketPrice;
use App\Models\SpecialProduct;
use App\Services\MarketDistanceService;
use App\Services\MarketPriceService;
use App\Services\PlaceSearchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

/**
 * F12: market locations and distances (markets.index, markets.map, markets.show). Public: anyone can find markets.
 * The visitor's location comes from the URL and is never stored. Distances and journey times are worked out by
 * MarketDistanceService; places are found by PlaceSearchService; what each market trades comes from F11's prices
 * (MarketPriceService::groupsByMarket).
 */
class MarketLocationController extends Controller
{
    public function __construct(
        private readonly MarketDistanceService $distances,
        private readonly PlaceSearchService $places,
        private readonly MarketPriceService $prices,
    ) {}

    public function index(NearbyMarketsRequest $request): View
    {
        $location = $this->location($request, nameTheArea: true);
        $departure = $request->departure();
        $traded = $this->prices->groupsByMarket();
        $onlyIds = $this->marketsTrading($request->group(), $traded);

        [$latitude, $longitude] = $location['coordinates'] ?? [null, null];

        $nearby = $latitude !== null
            ? $this->distances->nearby($latitude, $longitude, $departure, $request->sort(), $onlyIds)
            : null;

        return view('markets.index', $location + [
            'nearby' => $nearby,
            // Without a location: every market, by district then name.
            'markets' => $nearby ? null : $this->marketQuery($onlyIds)->orderBy('district')->orderBy('name')->get(),
            'unlocated' => $this->marketQuery($onlyIds)->whereNull('latitude')->orderBy('name')->get(),
            'traded' => $traded,
            'group' => $request->group(),
            'departure' => $departure,
            'form' => $this->formValues($request, $location),
        ]);
    }

    /**
     * The map: every market with a location as a pin. The visitor clicks the map (or uses their location) and goes
     * to markets.index from that point. Nothing is sent to an outside service from here: the map pictures come
     * straight from OpenStreetMap to the browser.
     */
    public function map(NearbyMarketsRequest $request): View
    {
        $traded = $this->prices->groupsByMarket();
        $group = $request->group();
        $groupLabels = MarketPrice::groupLabels();

        $markets = $this->marketQuery($this->marketsTrading($group, $traded))
            ->whereNotNull('latitude')->orderBy('district')->orderBy('name')->get();

        return view('markets.map', [
            'markets' => $markets,
            'pins' => $markets->map(fn (Market $market) => [
                'name' => $market->displayName(),
                'area' => $market->upazila.', '.$market->district,
                'groups' => implode(', ', array_map(fn (string $code) => $groupLabels[$code], $traded[$market->id] ?? [])),
                'url' => route('markets.show', $market),
                'lat' => (float) $market->latitude,
                'lng' => (float) $market->longitude,
            ])->values(),
            'coordinates' => $request->coordinates(),
            'group' => $group,
        ]);
    }

    public function show(NearbyMarketsRequest $request, Market $market): View
    {
        $location = $this->location($request);
        $departure = $request->departure();
        [$latitude, $longitude] = $location['coordinates'] ?? [null, null];

        return view('markets.show', $location + [
            'market' => $market,
            'distance' => $latitude !== null ? $this->distances->toMarket($market, $latitude, $longitude, $departure) : null,
            'groups' => $this->prices->groupsByMarket()[$market->id] ?? [],
            // Special products seen here in the last 30 days (issue #71).
            'specials' => SpecialProduct::atMarket($market->id)->seenWithin(SpecialProduct::MARKET_PAGE_DAYS)
                ->with('market')->limit(SpecialProduct::SHOWN_LIMIT)->get(),
            'departure' => $departure,
            'form' => $this->formValues($request, $location),
        ]);
    }

    /**
     * The ids of the markets that trade $group, or null when every market is wanted.
     *
     * @param  array<int, list<string>>  $traded
     * @return list<int>|null
     */
    private function marketsTrading(?string $group, array $traded): ?array
    {
        if ($group === null) {
            return null;
        }

        return array_keys(array_filter($traded, fn (array $groups) => in_array($group, $groups, true)));
    }

    /** @param  list<int>|null  $onlyIds */
    private function marketQuery(?array $onlyIds): Builder
    {
        return Market::query()->when($onlyIds !== null, fn (Builder $query) => $query->whereIn('id', $onlyIds));
    }

    /**
     * Where the visitor is: coordinates from the URL, or the result of searching the typed place.
     * A search with several results asks the visitor to choose one; with one result it is used straight away.
     * placeName is what the place box shows: the found place, the chosen place, or the area around the position.
     *
     * @return array{coordinates: array{0: float, 1: float}|null, placeName: string|null, query: string|null, choices: list<array<string, mixed>>|null, searchFailed: bool}
     */
    private function location(NearbyMarketsRequest $request, bool $nameTheArea = false): array
    {
        $result = [
            'coordinates' => $request->coordinates(),
            'placeName' => $request->placeName(),
            'query' => $request->placeQuery(),
            'choices' => null,
            'searchFailed' => false,
        ];

        if ($result['query'] === null) {
            // "Use my location" sends only the position: name the area, so the place box (index only) can show it.
            if ($nameTheArea && $result['coordinates'] !== null && $result['placeName'] === null) {
                $result['placeName'] = $this->places->nameOf(...$result['coordinates']) ?? __('your current location');
            }

            return $result;
        }

        $found = $this->places->search($result['query']);
        if ($found === null) {
            $result['searchFailed'] = true;
        } elseif (count($found) === 1) {
            $result['coordinates'] = [$found[0]['latitude'], $found[0]['longitude']];
            $result['placeName'] = $found[0]['label'];
        } else {
            $result['choices'] = $found; // none, or several to choose from
        }

        return $result;
    }

    /**
     * What the location form shows. The place box shows the place in use; after a search that found no single
     * place (none, several, or the search failed), it keeps the visitor's text so it can be corrected.
     *
     * @param  array<string, mixed>  $location
     * @return array{q: string, day: string, time: string, sort: string}
     */
    private function formValues(NearbyMarketsRequest $request, array $location): array
    {
        $unresolved = $location['query'] !== null && ($location['choices'] !== null || $location['searchFailed']);

        return [
            'q' => (string) ($unresolved ? $location['query'] : $location['placeName']),
            'day' => $request->departureDay(),
            'time' => $request->departure()->format('H:i'),
            'sort' => $request->sort(),
        ];
    }
}
