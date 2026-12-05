<?php

namespace App\Http\Controllers;

use App\Http\Requests\Markets\NearbyMarketsRequest;
use App\Models\Market;
use App\Services\MarketDistanceService;
use App\Services\PlaceSearchService;
use Illuminate\View\View;

/**
 * F12: market locations and distances (markets.index, markets.show). Public: farmers and buyers find nearby markets.
 * The visitor's location comes from the URL and is never stored. Distances and journey times are worked out by
 * MarketDistanceService; typed places are found by PlaceSearchService. The map (markets.map) comes in slice 2.
 */
class MarketLocationController extends Controller
{
    public function __construct(
        private readonly MarketDistanceService $distances,
        private readonly PlaceSearchService $places,
    ) {}

    public function index(NearbyMarketsRequest $request): View
    {
        $location = $this->location($request, nameTheArea: true);
        $departure = $request->departure();

        [$latitude, $longitude] = $location['coordinates'] ?? [null, null];

        $nearby = $latitude !== null
            ? $this->distances->nearby($latitude, $longitude, $departure, $request->sort())
            : null;

        return view('markets.index', $location + [
            'nearby' => $nearby,
            // Without a location: every market, by district then name.
            'markets' => $nearby ? null : Market::query()->orderBy('district')->orderBy('name')->get(),
            'unlocated' => Market::query()->whereNull('latitude')->orderBy('name')->get(),
            'departure' => $departure,
            'form' => $this->formValues($request, $location),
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
            'departure' => $departure,
            'form' => $this->formValues($request, $location),
        ]);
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
