<?php

namespace App\Services;

use App\Models\MarketPrice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * F13: market price comparison rules (route market-prices.compare, PriceComparisonController). Ranks one product's
 * latest price at every market for selling or buying, works out each price's gap from the best one, and, with the
 * visitor's location, what each market is worth after transport. Read-only: prices are recorded through F11's
 * MarketPriceService, which also supplies the latest prices compared here. Exact (brick/math), never floats.
 * Spec: docs/features/F13-market-price-comparison.md.
 */
class PriceComparisonService
{
    /** "sell" ranks the highest price first, "buy" the cheapest first. */
    public const MODES = ['sell', 'buy'];

    /** Latest prices from the last 7 days (today and the 6 days before, Dhaka) are compared as current. */
    public const RECENT_DAYS = 7;

    /**
     * "After transport" defaults, used until the visitor changes them: the quantity in the product's unit
     * (wholesale 100, retail 10), the goods rate (Taka per tonne per km, wholesale only) and the person's own travel
     * cost (Taka per km). Retail is for at most 20 units: more than that has no retail transport figures.
     */
    public const DEFAULT_QUANTITY = '100';

    public const DEFAULT_RETAIL_QUANTITY = '10';

    public const RETAIL_MAX_QUANTITY = '20';

    public const DEFAULT_RATE = '500';

    public const DEFAULT_TRAVEL = '40';

    public const MAX_QUANTITY = '1000000';

    public const MAX_RATE = '10000';

    public function __construct(private readonly MarketPriceService $prices) {}

    /**
     * One product's latest ACTUAL price at each market, for one price type (retail and wholesale are never
     * mixed), ranked for selling (highest first) or buying (cheapest first). Read-only; two queries (the prices and
     * their markets), however many markets there are.
     *
     * The prices come from F11's MarketPriceService::latestPrices() (newest date, then the latest session, then the
     * highest id; estimates and withdrawn entries never count).
     *  - If any market's latest price is from the last RECENT_DAYS days, only those are ranked ("recent"
     *    is true); markets whose latest price is older are returned separately, newest first, not ranked.
     *  - If none is that recent, every market's latest price is ranked ("recent" is false), so the comparison still
     *    works; the page shows how old each price is.
     * Ties are ordered by market name, then market id, so the order never changes between visits.
     *
     * "gaps" holds, for each ranked price, its gap from the best price and its Highest/Lowest mark (comparisonGaps).
     *
     * @return array{ranked: Collection<int, MarketPrice>, older: Collection<int, MarketPrice>, recent: bool, gaps: list<array{amount: string, percent: string, best: bool, highest: bool, lowest: bool}>}
     */
    public function comparison(string $itemCode, string $priceType, string $mode): array
    {
        $latest = $this->prices->latestPrices($itemCode, $priceType);

        $since = Carbon::parse(MarketPrice::today())->subDays(self::RECENT_DAYS - 1)->toDateString();
        [$recent, $older] = $latest->partition(fn (MarketPrice $price) => $price->price_date->toDateString() >= $since);
        $hasRecent = $recent->isNotEmpty();

        $byPrice = function (MarketPrice $a, MarketPrice $b) use ($mode) {
            $order = BigDecimal::of((string) $a->unit_price)->compareTo((string) $b->unit_price);

            return ($mode === 'buy' ? $order : -$order)
                ?: strcmp($a->market->name, $b->market->name)
                ?: $a->market_id <=> $b->market_id;
        };

        $ranked = ($hasRecent ? $recent : $latest)->sort($byPrice)->values();

        return [
            'ranked' => $ranked,
            'older' => $hasRecent
                ? $older->sort(fn (MarketPrice $a, MarketPrice $b) => $b->price_date <=> $a->price_date ?: strcmp($a->market->name, $b->market->name))->values()
                : collect(),
            'recent' => $hasRecent,
        ] + $this->comparisonGaps($ranked, $mode);
    }

    /**
     * For each ranked price, in ranked order: how far it is from the best one (the highest when selling, the lowest
     * when buying) in Taka (2 decimals) and as a percent of the best price (1 decimal, rounded half up), whether it is
     * the best, and whether it is the highest or lowest. Highest/lowest are only marked when the prices differ.
     * Exact (brick/math), never floats. Older, unranked prices are not compared, so they get no gap.
     *
     * @param  Collection<int, MarketPrice>  $ranked
     * @return array{gaps: list<array{amount: string, percent: string, best: bool, highest: bool, lowest: bool}>}
     */
    private function comparisonGaps(Collection $ranked, string $mode): array
    {
        if ($ranked->isEmpty()) {
            return ['gaps' => []];
        }

        $prices = $ranked->map(fn (MarketPrice $price) => BigDecimal::of((string) $price->unit_price))->all();
        $highest = BigDecimal::max(...$prices);
        $lowest = BigDecimal::min(...$prices);
        $best = $mode === 'buy' ? $lowest : $highest;
        $differ = ! $highest->isEqualTo($lowest);

        return ['gaps' => array_map(function (BigDecimal $price) use ($best, $highest, $lowest, $differ) {
            $gap = $price->minus($best)->abs();

            return [
                'amount' => (string) $gap->toScale(2),
                'percent' => (string) $gap->multipliedBy(100)->dividedBy($best, 1, RoundingMode::HalfUp),
                'best' => $gap->isZero(),
                'highest' => $differ && $price->isEqualTo($highest),
                'lowest' => $differ && $price->isEqualTo($lowest),
            ];
        }, $prices)];
    }

    /** Retail transport is for small amounts: more than 20 units (kg, litre or dozen) must be compared as wholesale. */
    public static function exceedsRetailLimit(string $priceType, string $quantity): bool
    {
        return $priceType === 'retail' && BigDecimal::of($quantity)->isGreaterThan(self::RETAIL_MAX_QUANTITY);
    }

    /**
     * "After transport": what each ranked market is worth once transport is paid for. km is the road distance
     * shown (rounded to 0.1 km). Each part is rounded half up to paisa, so the parts shown add up to the total.
     *  - Wholesale: the goods one way (quantity as tonnes × km × Taka per tonne per km; litres and dozens count as kg)
     *    plus the person's own trip one way (km × Taka per km): selling, the goods go and the person comes back alone;
     *    buying, the person goes alone and the goods come back.
     *  - Retail: only the person's own trip, there and back (2 × km × Taka per km).
     *  - Selling: total = price × quantity − transport (negative = a loss). Buying: total = price × quantity + transport.
     * "order" lists the rows most profitable first: the highest total when selling, the lowest when buying; ties go to
     * the shorter journey, then the market name; markets without a location (no route, no figures) come last, in
     * price order. "best" marks the first one, only when at least two markets can be compared.
     * Journey time is shown, never turned into money. Exact (brick/math), never floats.
     *
     * @param  Collection<int, MarketPrice>  $ranked  comparison()['ranked']
     * @param  array<int, array<string, mixed>>  $routes  market id => MarketDistanceService row (km, traffic_minutes, by_road)
     * @return array{rows: list<array{km: ?string, minutes: ?int, by_road: bool, goods_cost: ?string, travel_cost: ?string, transport: ?string, total: ?string, loss: bool, best: bool}>, order: list<int>}
     */
    public function afterTransport(Collection $ranked, array $routes, string $quantity, string $goodsRate,
        string $travelRate, string $mode, string $priceType): array
    {
        $quantity = BigDecimal::of($quantity);
        $wholesale = $priceType === 'wholesale';

        $rows = $ranked->map(function (MarketPrice $price) use ($routes, $quantity, $goodsRate, $travelRate, $mode, $wholesale) {
            $route = $routes[$price->market_id] ?? null;
            if ($route === null) {
                return ['km' => null, 'minutes' => null, 'by_road' => false, 'goods_cost' => null, 'travel_cost' => null,
                    'transport' => null, 'total' => null, 'loss' => false, 'best' => false];
            }

            $km = BigDecimal::of(number_format((float) $route['km'], 1, '.', ''));
            $goodsCost = $wholesale
                ? $quantity->multipliedBy($km)->multipliedBy($goodsRate)->dividedBy(1000, 2, RoundingMode::HalfUp)
                : BigDecimal::zero()->toScale(2);
            $travelCost = $km->multipliedBy($wholesale ? 1 : 2)->multipliedBy($travelRate)->toScale(2, RoundingMode::HalfUp);
            $transport = $goodsCost->plus($travelCost);
            $goods = BigDecimal::of((string) $price->unit_price)->multipliedBy($quantity)->toScale(2, RoundingMode::HalfUp);
            $total = $mode === 'buy' ? $goods->plus($transport) : $goods->minus($transport);

            return [
                'km' => (string) $km,
                'minutes' => $route['traffic_minutes'],
                'by_road' => (bool) $route['by_road'],
                'goods_cost' => (string) $goodsCost,
                'travel_cost' => (string) $travelCost,
                'transport' => (string) $transport,
                'total' => (string) $total,
                'loss' => $total->isNegative(),
                'best' => false,
            ];
        })->all();

        $names = $ranked->map(fn (MarketPrice $price) => $price->market->name)->all();
        $withFigures = array_keys(array_filter($rows, fn (array $row) => $row['total'] !== null));
        $without = array_keys(array_filter($rows, fn (array $row) => $row['total'] === null));

        usort($withFigures, function (int $a, int $b) use ($rows, $names, $mode) {
            $order = BigDecimal::of($rows[$a]['total'])->compareTo($rows[$b]['total']);

            return ($mode === 'buy' ? $order : -$order)
                ?: ($rows[$a]['minutes'] ?? PHP_INT_MAX) <=> ($rows[$b]['minutes'] ?? PHP_INT_MAX)
                ?: strcmp($names[$a], $names[$b]);
        });

        if (count($withFigures) >= 2) {
            $rows[$withFigures[0]]['best'] = true;
        }

        return ['rows' => $rows, 'order' => array_merge($withFigures, $without)];
    }
}
