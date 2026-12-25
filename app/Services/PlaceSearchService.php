<?php

namespace App\Services;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * F12: places and coordinates, using Nominatim (OpenStreetMap's free place search).
 * Spec: docs/features/F12-market-location-distance.md.
 * - search(): a typed place ("Shibganj, Bogura", "মহাস্থান") to coordinates, limited to Bangladesh.
 * - nameOf(): a position from "Use my location" to the name of its area ("Gulshan, Dhaka"), for the place box.
 * - locate(): both together, for a location form (F12's market pages and F13's price comparison).
 *
 * Nominatim's usage policy is followed here:
 * - at most 1 request per second for the whole website (a shared rate limiter);
 * - an identifying User-Agent (config/services.php);
 * - results are cached (a week), so a repeated request never reaches Nominatim;
 * - one request per press of a button, never while typing.
 * Positions are rounded to about 100 m before they are sent. Nothing typed or sent is stored.
 */
class PlaceSearchService
{
    public const MAX_RESULTS = 5;

    public const CACHE_SECONDS = 604800;

    /** Nominatim's detail level for nameOf(): 14 is a neighbourhood or suburb. */
    private const AREA_ZOOM = 14;

    /**
     * Where the visitor is, for a location form (F12's market pages, F13's comparison): the coordinates from the URL,
     * or the result of searching the typed place. A search with several results asks the visitor to choose one; with
     * one result it is used straight away. placeName is the place in use: the found place, the chosen place, or (with
     * $nameTheArea) the name of the area around a position sent by "Use my location". placeBox is what the place box
     * shows: the place in use, or, after a search that found no single place (none, several, or the search failed), the
     * visitor's own text so it can be corrected.
     *
     * @param  array{0: float, 1: float}|null  $coordinates
     * @return array{coordinates: array{0: float, 1: float}|null, placeName: string|null, query: string|null, choices: list<array<string, mixed>>|null, searchFailed: bool, placeBox: string}
     */
    public function locate(?string $query, ?array $coordinates, ?string $placeName, bool $nameTheArea = false): array
    {
        $result = ['coordinates' => $coordinates, 'placeName' => $placeName, 'query' => $query, 'choices' => null, 'searchFailed' => false];

        if ($query === null) {
            if ($nameTheArea && $coordinates !== null && $placeName === null) {
                $result['placeName'] = $this->nameOf(...$coordinates) ?? __('your current location');
            }

            return $this->withPlaceBox($result);
        }

        $found = $this->search($query);
        if ($found === null) {
            $result['searchFailed'] = true;
        } elseif (count($found) === 1) {
            $result['coordinates'] = [$found[0]['latitude'], $found[0]['longitude']];
            $result['placeName'] = $found[0]['label'];
        } else {
            $result['choices'] = $found; // none, or several to choose from
        }

        return $this->withPlaceBox($result);
    }

    /** Adds placeBox (see locate()) to a location result. */
    private function withPlaceBox(array $result): array
    {
        $unresolved = $result['query'] !== null && ($result['choices'] !== null || $result['searchFailed']);

        return $result + ['placeBox' => (string) ($unresolved ? $result['query'] : $result['placeName'])];
    }

    /**
     * The places found (maybe none), or null when the search service is unavailable or busy.
     *
     * @return list<array{label: string, latitude: float, longitude: float}>|null
     */
    public function search(string $query): ?array
    {
        $query = Str::squish($query);
        $cacheKey = 'f12:places:'.$this->language().':'.sha1(mb_strtolower($query));

        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        $places = $this->limited(fn () => $this->askPlaces($query));
        if ($places !== null) {
            Cache::put($cacheKey, $places, self::CACHE_SECONDS);
        }

        return $places;
    }

    /** The name of the area around a position, or null when it cannot be found right now. */
    public function nameOf(float $latitude, float $longitude): ?string
    {
        $latitude = round($latitude, MarketDistanceService::LOCATION_PRECISION);
        $longitude = round($longitude, MarketDistanceService::LOCATION_PRECISION);
        $cacheKey = 'f12:place-name:'.$this->language().':'.$latitude.','.$longitude;

        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        $name = $this->limited(fn () => $this->askName($latitude, $longitude));
        if ($name !== null) {
            Cache::put($cacheKey, $name, self::CACHE_SECONDS);
        }

        return $name;
    }

    /** Names in the page language first. */
    private function language(): string
    {
        return app()->getLocale() === 'bn' ? 'bn,en' : 'en,bn';
    }

    /**
     * Runs $request within the website-wide limit of 1 request per second. If another visitor has just used it,
     * waits once and tries again; still busy gives null.
     */
    private function limited(Closure $request): mixed
    {
        // attempt() gives false when the limit is reached; the answer is wrapped because an empty list is falsy.
        $wrapped = fn () => ['answer' => $request()];
        $result = RateLimiter::attempt('nominatim-search', 1, $wrapped, 1);
        if ($result === false) {
            sleep(1);
            $result = RateLimiter::attempt('nominatim-search', 1, $wrapped, 1);
        }

        return is_array($result) ? $result['answer'] : null;
    }

    /** @param  array<string, mixed>  $query */
    private function get(string $path, array $query): ?Response
    {
        try {
            $response = Http::withUserAgent((string) config('services.nominatim.user_agent'))
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout((int) config('services.nominatim.timeout'))
                ->get(rtrim((string) config('services.nominatim.base_url'), '/').$path, $query + [
                    'format' => 'jsonv2',
                    'accept-language' => $this->language(),
                ]);
        } catch (ConnectionException) {
            Log::warning('F12: Nominatim could not be reached.');

            return null;
        }

        if (! $response->successful() || ! is_array($response->json())) {
            Log::warning('F12: Nominatim gave no usable answer.', ['status' => $response->status()]);

            return null;
        }

        return $response;
    }

    /** @return list<array{label: string, latitude: float, longitude: float}>|null */
    private function askPlaces(string $query): ?array
    {
        $response = $this->get('/search', ['q' => $query, 'countrycodes' => 'bd', 'limit' => self::MAX_RESULTS]);
        if ($response === null) {
            return null;
        }

        $places = [];
        foreach ($response->json() as $result) {
            if (! is_array($result) || ! is_numeric($result['lat'] ?? null) || ! is_numeric($result['lon'] ?? null)) {
                continue;
            }
            $places[] = [
                'label' => $this->shortLabel((string) ($result['display_name'] ?? $query)),
                'latitude' => (float) $result['lat'],
                'longitude' => (float) $result['lon'],
            ];
        }

        return $places;
    }

    private function askName(float $latitude, float $longitude): ?string
    {
        $response = $this->get('/reverse', ['lat' => $latitude, 'lon' => $longitude, 'zoom' => self::AREA_ZOOM]);
        $name = $response?->json('display_name');

        return is_string($name) && trim($name) !== '' ? $this->shortLabel($name) : null;
    }

    /** Nominatim's full address is long; the first three parts ("Mahasthan, Shibganj, Bogura") are enough. */
    private function shortLabel(string $displayName): string
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', $displayName)), fn (string $part) => $part !== ''));

        return Str::limit(implode(', ', array_slice($parts, 0, 3)), 110, '…'); // fits the 120-character place box
    }
}
