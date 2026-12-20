<?php

namespace App\Services;

use App\Models\CropListing;
use App\Models\MarketPrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * F14: where everything goes on the price trend chart (resources/views/market-prices/_trend-chart.blade.php).
 * The chart is an SVG drawn on the server, without JavaScript or a package. Across, positions are percentages of the
 * width, so the same drawing fits a phone and a wide screen while its text keeps its size; down, they are pixels.
 *
 * It only places the prices MarketPriceService::trend() returned: it never adds, averages or guesses one. Positions
 * are drawing geometry, so plain floats are fine here; every price shown as text is the saved decimal.
 */
class PriceTrendChart
{
    /** The line joins two prices only when at most this many days between them have no price. Otherwise it breaks. */
    public const MAX_MISSING_DAYS = 7;

    /** With a longer period the dots would touch, so only the marked and the unconnected days keep one. */
    private const DOTS_UP_TO_DAYS = 30;

    public const HEIGHT = 288;

    /** The highest and lowest grid line, in pixels from the top. */
    private const TOP = 48;

    private const BOTTOM = 240;

    /** The first and last day, in percent of the width (room for the dots at both ends). */
    private const LEFT = 1.5;

    private const RIGHT = 98.5;

    /**
     * The whole chosen period is on the axis, so days without a price show as empty space.
     *
     * @param  array{days: Collection<int, array{price: MarketPrice, low: string, high: string, entries: int}>, summary: ?array, older: ?MarketPrice}  $trend  MarketPriceService::trend() with the same $days
     * @return array{ticks: list<array{y: float, label: string}>, dates: list<array{x: float, label: string, anchor: string}>, lines: list<array{x1: float, y1: float, x2: float, y2: float}>, points: list<array{price: MarketPrice, x: float, y: float, dot: bool, mark: ?string, anchor: string, band_x: float, band_width: float}>, broken: bool, from_zero: bool}|null null with fewer than two days: there is no line to draw
     */
    public function build(array $trend, int $days): ?array
    {
        if ($trend['days']->count() < 2) {
            return null;
        }

        $first = Carbon::parse(MarketPrice::today())->subDays($days - 1);
        $perDay = (self::RIGHT - self::LEFT) / ($days - 1);
        $x = fn (int $day) => round(self::LEFT + $day * $perDay, 3);

        $lowest = $trend['summary']['lowest'];
        $highest = $trend['summary']['highest'];
        $ticks = $this->priceTicks((float) $lowest->unit_price, (float) $highest->unit_price);
        $from = $ticks[0];
        $y = fn (float $price) => round(self::BOTTOM - ($price - $from) / (end($ticks) - $from) * (self::BOTTOM - self::TOP), 1);
        $differ = $lowest->unit_price !== $highest->unit_price;

        $points = $lines = [];
        $broken = false;
        $previousDay = null;
        foreach ($trend['days']->values() as $i => ['price' => $price]) {
            $day = (int) $first->diffInDays(Carbon::parse($price->price_date->toDateString()));
            $points[$i] = [
                'price' => $price,
                'x' => $x($day),
                'y' => $y((float) $price->unit_price),
                'dot' => $days <= self::DOTS_UP_TO_DAYS,
                'mark' => match (true) {
                    $differ && $price->is($highest) => 'highest',
                    $differ && $price->is($lowest) => 'lowest',
                    default => null,
                },
                'anchor' => $this->anchor($x($day)),
                // The area that reacts to the pointer is the whole day, much easier to hit than the dot.
                'band_x' => round($x($day) - $perDay / 2, 3),
                'band_width' => round($perDay, 3),
                'joined' => false,
            ];

            if ($previousDay !== null) {
                if ($day - $previousDay - 1 <= self::MAX_MISSING_DAYS) {
                    $lines[] = ['x1' => $points[$i - 1]['x'], 'y1' => $points[$i - 1]['y'], 'x2' => $points[$i]['x'], 'y2' => $points[$i]['y']];
                    $points[$i - 1]['joined'] = $points[$i]['joined'] = true;
                } else {
                    $broken = true;
                }
            }
            $previousDay = $day;
        }

        $last = array_key_last($points);
        foreach ($points as $i => $point) {
            $points[$i]['dot'] = $point['dot'] || $point['mark'] !== null || ! $point['joined'] || $i === $last;
            unset($points[$i]['joined']);
        }

        return [
            'ticks' => array_map(fn (float $price) => ['y' => $y($price), 'label' => $this->priceLabel($price, $ticks[1] - $ticks[0])], $ticks),
            'dates' => $this->dateLabels($first, $days, $x),
            'lines' => $lines,
            'points' => $points,
            'broken' => $broken,
            'from_zero' => $from == 0.0,
        ];
    }

    /**
     * Three to six round prices that enclose the lowest and highest. The scale covers at least a tenth of the highest
     * price, so a change of a few paisa does not look like a jump.
     *
     * @return list<float>
     */
    private function priceTicks(float $lowest, float $highest): array
    {
        $span = max($highest - $lowest, $highest * 0.1, 0.04);
        $raw = $span / 4;
        $magnitude = 10 ** floor(log10($raw));
        $step = $magnitude * 10;
        foreach ([1, 2, 5] as $factor) {
            if ($factor * $magnitude >= $raw) {
                $step = $factor * $magnitude;
                break;
            }
        }

        $middle = ($highest + $lowest) / 2;
        $start = (int) floor(round(max(0, min($lowest, $middle - $span / 2)) / $step, 6));
        $stop = (int) ceil(round(max($highest, $middle + $span / 2) / $step, 6));

        return array_map(fn (int $n) => round($n * $step, 2), range($start, $stop));
    }

    private function priceLabel(float $price, float $step): string
    {
        return CropListing::localiseDigits('৳ '.number_format($price, $step >= 1 ? 0 : 2));
    }

    /** @return list<array{x: float, label: string, anchor: string}> four dates: the first, the last and two between */
    private function dateLabels(Carbon $first, int $days, callable $x): array
    {
        $format = $days > 90 ? 'M Y' : 'j M'; // a year crosses into another one, so it names the year

        return array_map(function (int $part) use ($first, $days, $x, $format) {
            $day = (int) round(($days - 1) * $part / 3);

            return [
                'x' => $x($day),
                'label' => CropListing::localiseDigits($first->copy()->addDays($day)->translatedFormat($format)),
                'anchor' => ['start', 'middle', 'middle', 'end'][$part],
            ];
        }, [0, 1, 2, 3]);
    }

    /** Text near an edge is written inwards, so it is never cut off. */
    private function anchor(float $x): string
    {
        return $x < 12 ? 'start' : ($x > 88 ? 'end' : 'middle');
    }
}
