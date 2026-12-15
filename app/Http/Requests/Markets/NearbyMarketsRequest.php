<?php

namespace App\Http\Requests\Markets;

use App\Http\Requests\Cattle\NormalisesBanglaDigits;
use App\Models\MarketPrice;
use App\Services\MarketDistanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * F12: the visitor's location and departure time on the market pages (markets.index, markets.show). Everything
 * arrives in the URL (GET), so a result can be refreshed or shared, and nothing about the location is stored.
 *
 * - The location is lat + lng (from "Use my location" or a chosen search result), or q: a typed place to search.
 *   The place box shows the name of the location in use (sent back as "place"). Left as it is, the same location
 *   is used again; changed, the new text is searched and replaces the old location.
 * - Only places in Bangladesh are accepted (a box around the country).
 * - The departure is today or tomorrow at a time (default: now, Dhaka time); it sets the traffic multiplier.
 * - group (optional) keeps only the markets that trade a product group (F11 prices of the last 30 days).
 * - Bangla digits are accepted in the coordinates and the time. Anyone may use these pages: no authorize() rule.
 */
class NearbyMarketsRequest extends FormRequest
{
    use ChoosesLocation, NormalisesBanglaDigits;

    /** A box around Bangladesh: south, north, west, east. */
    public const BANGLADESH = ['south' => 20.5, 'north' => 26.7, 'west' => 87.9, 'east' => 92.8];

    /** A wrong value (typed into the URL) sends the visitor back to the plain market list with the error shown. */
    protected $redirectRoute = 'markets.index';

    protected function prepareForValidation(): void
    {
        $this->normaliseDigits(['lat', 'lng', 'time']);
    }

    public function rules(): array
    {
        return $this->locationRules() + [
            'day' => ['nullable', Rule::in(['today', 'tomorrow'])],
            'time' => ['nullable', 'date_format:H:i'],
            'sort' => ['nullable', Rule::in(MarketDistanceService::SORTS)],
            'group' => ['nullable', Rule::in(MarketPrice::GROUPS)], // only markets that trade this product group
        ];
    }

    public function messages(): array
    {
        return $this->locationMessages();
    }

    public function attributes(): array
    {
        return $this->locationAttributes() + [
            'day' => __('day'),
            'time' => __('departure time'),
            'sort' => __('order'),
            'group' => __('product group'),
        ];
    }

    public function departure(): CarbonImmutable
    {
        $now = CarbonImmutable::now(MarketPrice::TIMEZONE);
        $day = $this->validated('day') === 'tomorrow' ? $now->addDay() : $now;
        $time = $this->validated('time');

        return $time === null ? $day : $day->setTimeFromTimeString($time);
    }

    public function departureDay(): string
    {
        return $this->validated('day') ?? 'today';
    }

    public function sort(): string
    {
        return $this->validated('sort') ?? 'distance';
    }

    /** The product group the visitor wants markets for, or null for every market. */
    public function group(): ?string
    {
        return $this->validated('group') ?: null;
    }
}
