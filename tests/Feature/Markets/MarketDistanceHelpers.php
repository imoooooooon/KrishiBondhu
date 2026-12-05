<?php

namespace Tests\Feature\Markets;

use App\Models\Market;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Shared test set-up for F12. Tests never reach the real OSRM or Nominatim: both are faked here.
 * The markets migration inserts the 8 real initial markets with their coordinates.
 */
trait MarketDistanceHelpers
{
    /** Gulshan, Dhaka. Three decimals, so rounding does not move it. */
    protected const GULSHAN = ['lat' => 23.81, 'lng' => 90.41];

    /** A Saturday at noon, Dhaka time: "normal daytime traffic" (× 1.5). */
    protected function atSaturdayNoon(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00', 'Asia/Dhaka'));
    }

    protected function market(string $name): Market
    {
        return Market::where('name', $name)->firstOrFail();
    }

    /**
     * Fake OSRM's table service. $roads: market name => [road km, clear-road minutes]; any other market gets
     * 500 km and 600 minutes. The answer follows the points in the request, like the real service.
     * Nominatim's search is faked as "no places" unless $places is given; its reverse lookup (position to area
     * name) answers $areaName, or fails when $areaName is null.
     *
     * @param  array<string, array{0: float, 1: int}>  $roads
     * @param  list<array<string, mixed>>|null  $places  Nominatim's JSON results
     */
    protected function fakeServices(array $roads = [], ?array $places = null, ?string $areaName = 'Gulshan 2, Gulshan, Dhaka, Dhaka Metropolitan'): void
    {
        $byPoint = [];
        foreach (Market::whereNotNull('latitude')->get() as $market) {
            $point = sprintf('%.6F,%.6F', $market->longitude, $market->latitude);
            $byPoint[$point] = $roads[$market->name] ?? [500.0, 600];
        }

        Http::fake([
            '*/table/v1/driving/*' => function (Request $request) use ($byPoint) {
                $path = parse_url($request->url(), PHP_URL_PATH);
                $points = explode(';', urldecode(substr($path, strrpos($path, '/') + 1)));
                $meters = [0];
                $seconds = [0];
                foreach (array_slice($points, 1) as $point) {
                    [$km, $minutes] = $byPoint[$point] ?? [500.0, 600];
                    $meters[] = $km * 1000;
                    $seconds[] = $minutes * 60;
                }

                return Http::response(['code' => 'Ok', 'distances' => [$meters], 'durations' => [$seconds]]);
            },
            '*/search*' => Http::response($places ?? []),
            '*/reverse*' => $areaName === null ? Http::response(['error' => 'Unable to geocode']) : Http::response(['display_name' => $areaName]),
        ]);
    }

    /** @return list<array<string, mixed>> */
    protected function nominatimPlace(string $displayName, float $lat, float $lng): array
    {
        return ['lat' => (string) $lat, 'lon' => (string) $lng, 'display_name' => $displayName, 'type' => 'administrative'];
    }

    /** The OSRM requests sent during the test. */
    protected function osrmRequests(): array
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), '/table/v1/driving/'))->values()->all();
    }

    protected function nominatimRequests(): array
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), '/search'))->values()->all();
    }

    protected function reverseRequests(): array
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), '/reverse'))->values()->all();
    }
}
