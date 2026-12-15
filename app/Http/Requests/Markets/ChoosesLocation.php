<?php

namespace App\Http\Requests\Markets;

use Illuminate\Support\Str;

/**
 * The visitor's location in a GET form (F12's market pages and F13's price comparison):
 * lat + lng (from "Use my location", a map pin or a chosen search result), or q: a typed place to search.
 * The place box shows the name of the location in use (sent back as "place"). Left as it is, the same location is
 * used again; changed, the new text is searched and replaces the old location. Only places in Bangladesh count.
 * Nothing about the location is stored.
 */
trait ChoosesLocation
{
    /** @return array<string, list<string>> */
    protected function locationRules(): array
    {
        $box = NearbyMarketsRequest::BANGLADESH;

        return [
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:'.$box['south'].','.$box['north']],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:'.$box['west'].','.$box['east']],
            'q' => ['nullable', 'string', 'max:120'], // as long as a place name, which the box may show
            'place' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    protected function locationMessages(): array
    {
        $outside = __('This location is outside Bangladesh. Markets can only be found from places in Bangladesh.');

        return ['lat.between' => $outside, 'lng.between' => $outside];
    }

    /** @return array<string, string> */
    protected function locationAttributes(): array
    {
        return ['lat' => __('latitude'), 'lng' => __('longitude'), 'q' => __('place'), 'place' => __('place name')];
    }

    /** The typed place to search for, or null: empty, or still the name of the location in use. */
    public function placeQuery(): ?string
    {
        $query = Str::squish((string) $this->validated('q'));
        $unchanged = $this->validated('lat') !== null && $query === Str::squish((string) $this->validated('place'));

        return $query === '' || $unchanged ? null : $query;
    }

    /** @return array{0: float, 1: float}|null [latitude, longitude], when a typed place is not waiting to be searched */
    public function coordinates(): ?array
    {
        if ($this->placeQuery() !== null || $this->validated('lat') === null) {
            return null;
        }

        return [(float) $this->validated('lat'), (float) $this->validated('lng')];
    }

    public function placeName(): ?string
    {
        $name = Str::squish((string) $this->validated('place'));

        return $name === '' ? null : $name;
    }
}
