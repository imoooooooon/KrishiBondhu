<?php

namespace App\Services;

use App\Models\CropListing;
use App\Models\Market;
use App\Models\MarketPrice;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * F12: how far each market is from a visitor's location, by road, and how long the journey takes with traffic.
 * Spec: docs/features/F12-market-location-distance.md.
 *
 * Rules:
 * - Road distance and the driving time on clear roads come from OSRM (OpenStreetMap routing, free). One request
 *   covers all the nearest markets. Results are cached for a day: roads do not change by the hour.
 * - OSRM has no traffic data, so the journey time is the clear-road time multiplied by a traffic multiplier for
 *   the departure time (Dhaka time). The multipliers are the team's assumptions, not measured data (see TRAFFIC).
 * - If OSRM cannot be reached or finds no road, the straight-line ("as the crow flies") distance is shown instead,
 *   clearly labelled, and there is no journey time. The page never fails because of OSRM.
 * - The visitor's location is rounded to 3 decimal places (about 100 m) before anything uses it; it is not stored.
 */
class MarketDistanceService
{
    /** Only the nearest markets (by straight line) are sent to OSRM, so one request stays small. */
    public const ROUTED_LIMIT = 25;

    public const CACHE_SECONDS = 86400;

    /** Decimal places kept from the visitor's location: 3 is about 100 m. */
    public const LOCATION_PRECISION = 3;

    /**
     * Journey time = clear-road time × this multiplier, by departure time (Asia/Dhaka). Team assumption, 2026-12-05:
     * - rush:   Saturday to Thursday, 07:30–10:30 and 16:30–20:30
     * - day:    Saturday to Thursday, other hours from 06:00 to 22:00
     * - friday: Friday (weekend), 06:00–22:00
     * - night:  every day, 22:00–06:00
     */
    public const TRAFFIC = ['rush' => 2.0, 'day' => 1.5, 'friday' => 1.2, 'night' => 1.1];

    public const SORTS = ['distance', 'time'];

    private const EARTH_RADIUS_KM = 6371.0088;

    /** Which traffic period a departure falls in. Start times count, end times do not (10:30 is "day"). */
    public static function trafficPeriod(CarbonInterface $departure): string
    {
        $local = $departure->copy()->setTimezone(MarketPrice::TIMEZONE);
        $minute = $local->hour * 60 + $local->minute;

        if ($minute < 6 * 60 || $minute >= 22 * 60) {
            return 'night';
        }
        if ($local->isFriday()) {
            return 'friday';
        }
        $inRush = ($minute >= 7 * 60 + 30 && $minute < 10 * 60 + 30) || ($minute >= 16 * 60 + 30 && $minute < 20 * 60 + 30);

        return $inRush ? 'rush' : 'day';
    }

    /** @return array<string, string> period => label, for the page */
    public static function periodLabels(): array
    {
        return [
            'rush' => __('rush hour'),
            'day' => __('normal daytime traffic'),
            'friday' => __('Friday traffic'),
            'night' => __('light night traffic'),
        ];
    }

    /** Straight-line distance in km between two points (haversine formula). */
    public static function straightKm(float $fromLat, float $fromLng, float $toLat, float $toLng): float
    {
        $dLat = deg2rad($toLat - $fromLat);
        $dLng = deg2rad($toLng - $fromLng);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }

    /** "28.4 km" (Bangla digits on Bangla pages). */
    public static function formatKm(float $km): string
    {
        return CropListing::localiseDigits(number_format($km, 1)).' '.__('km');
    }

    /** "45 min" or "1 h 10 min" (Bangla digits on Bangla pages). */
    public static function formatMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;
        $text = match (true) {
            $hours === 0 => __(':m min', ['m' => $rest]),
            $rest === 0 => __(':h h', ['h' => $hours]),
            default => __(':h h :m min', ['h' => $hours, 'm' => $rest]),
        };

        return CropListing::localiseDigits($text);
    }

    /**
     * Markets with a location, nearest first, each with its distance and journey time from the visitor.
     * "by_road" is false when OSRM gave no answer: every row is then a straight-line distance.
     * $onlyMarketIds limits the list (e.g. to markets that trade fish); only those are sent to OSRM.
     * Only the nearest ROUTED_LIMIT markets are routed (one OSRM request); the rest show a straight-line distance.
     * $routeAll routes every listed market instead, ROUTED_LIMIT per OSRM request (F13 ranks markets across the
     * country and must not mix road and straight-line distances). If any request fails, all rows are straight-line.
     *
     * @param  list<int>|null  $onlyMarketIds
     * @return array{rows: Collection<int, array<string, mixed>>, by_road: bool, period: string, multiplier: float}
     */
    public function nearby(float $latitude, float $longitude, CarbonInterface $departure, string $sort = 'distance', ?array $onlyMarketIds = null, bool $routeAll = false): array
    {
        [$latitude, $longitude] = $this->rounded($latitude, $longitude);
        $period = self::trafficPeriod($departure);

        $markets = Market::query()->whereNotNull('latitude')
            ->when($onlyMarketIds !== null, fn ($query) => $query->whereIn('id', $onlyMarketIds))
            ->orderBy('name')->get()
            ->map(fn (Market $market) => [
                'market' => $market,
                'straight_km' => self::straightKm($latitude, $longitude, (float) $market->latitude, (float) $market->longitude),
            ])
            ->sortBy('straight_km')->values();

        $routes = [];
        foreach (($routeAll ? $markets : $markets->take(self::ROUTED_LIMIT))->pluck('market')->chunk(self::ROUTED_LIMIT) as $batch) {
            $batchRoutes = $this->roadRoutes($latitude, $longitude, $batch->values());
            if ($batchRoutes === null) {
                $routes = null;
                break;
            }
            $routes += $batchRoutes;
        }

        $rows = $markets->map(fn (array $entry) => $this->row($entry['market'], $entry['straight_km'], $routes[$entry['market']->id] ?? null, $period));

        $rows = $sort === 'time'
            ? $rows->sortBy([fn ($a, $b) => ($a['traffic_minutes'] ?? PHP_INT_MAX) <=> ($b['traffic_minutes'] ?? PHP_INT_MAX), fn ($a, $b) => $a['km'] <=> $b['km']])
            : $rows->sortBy('km');

        return ['rows' => $rows->values(), 'by_road' => $routes !== null, 'period' => $period, 'multiplier' => self::TRAFFIC[$period]];
    }

    /**
     * One market's distance and journey time from the visitor, or null when the market has no location.
     *
     * @return array<string, mixed>|null
     */
    public function toMarket(Market $market, float $latitude, float $longitude, CarbonInterface $departure): ?array
    {
        if (! $market->hasLocation()) {
            return null;
        }

        [$latitude, $longitude] = $this->rounded($latitude, $longitude);
        $period = self::trafficPeriod($departure);
        $routes = $this->roadRoutes($latitude, $longitude, collect([$market]));
        $straight = self::straightKm($latitude, $longitude, (float) $market->latitude, (float) $market->longitude);

        return $this->row($market, $straight, $routes[$market->id] ?? null, $period) + ['multiplier' => self::TRAFFIC[$period]];
    }

    /** @return array{0: float, 1: float} */
    private function rounded(float $latitude, float $longitude): array
    {
        return [round($latitude, self::LOCATION_PRECISION), round($longitude, self::LOCATION_PRECISION)];
    }

    /**
     * @param  array{meters: float, seconds: float}|null  $route
     * @return array<string, mixed>
     */
    private function row(Market $market, float $straightKm, ?array $route, string $period): array
    {
        $clearMinutes = $route ? max(1, (int) ceil(round($route['seconds'] / 60, 6))) : null;

        return [
            'market' => $market,
            'by_road' => $route !== null,
            'km' => $route ? $route['meters'] / 1000 : $straightKm, // what the list is sorted by and shows
            'straight_km' => $straightKm,
            'clear_minutes' => $clearMinutes,
            // round() first: 30 min × 1.1 is 33.000000000000004 in floating point, which must stay 33, not 34.
            'traffic_minutes' => $route ? max(1, (int) ceil(round($route['seconds'] * self::TRAFFIC[$period] / 60, 6))) : null,
            'period' => $period,
        ];
    }

    /**
     * Road distance and clear-road time from the visitor to each market, from OSRM's "table" service.
     * A market OSRM finds no road to is left out of the answer.
     *
     * @param  Collection<int, Market>  $markets
     * @return array<int, array{meters: float, seconds: float}>|null market id => route; null when OSRM failed
     */
    private function roadRoutes(float $latitude, float $longitude, Collection $markets): ?array
    {
        if ($markets->isEmpty()) {
            return [];
        }

        // OSRM wants "longitude,latitude"; the visitor is point 0, the markets follow in order.
        $points = collect([sprintf('%.6F,%.6F', $longitude, $latitude)])
            ->merge($markets->map(fn (Market $market) => sprintf('%.6F,%.6F', $market->longitude, $market->latitude)))
            ->implode(';');

        $cacheKey = 'f12:osrm:'.sha1($points);
        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        try {
            $response = Http::withUserAgent((string) config('services.nominatim.user_agent'))
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout((int) config('services.osrm.timeout'))
                ->get(rtrim((string) config('services.osrm.base_url'), '/').'/table/v1/driving/'.$points, [
                    'sources' => 0,
                    'annotations' => 'duration,distance',
                ]);
        } catch (ConnectionException) {
            Log::warning('F12: OSRM could not be reached; showing straight-line distances.');

            return null;
        }

        $meters = $response->json('distances.0');
        $seconds = $response->json('durations.0');

        if (! $response->successful() || $response->json('code') !== 'Ok' || ! is_array($meters) || ! is_array($seconds)
            || count($meters) !== $markets->count() + 1 || count($seconds) !== $markets->count() + 1) {
            Log::warning('F12: OSRM gave no usable answer; showing straight-line distances.', ['status' => $response->status()]);

            return null;
        }

        $routes = [];
        foreach ($markets->values() as $index => $market) {
            $distance = $meters[$index + 1];
            $duration = $seconds[$index + 1];
            if (is_numeric($distance) && is_numeric($duration)) {
                $routes[$market->id] = ['meters' => (float) $distance, 'seconds' => (float) $duration];
            }
        }

        Cache::put($cacheKey, $routes, self::CACHE_SECONDS);

        return $routes;
    }
}
