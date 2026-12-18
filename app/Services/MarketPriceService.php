<?php

namespace App\Services;

use App\Exceptions\MarketPriceConflictException;
use App\Models\MarketPrice;
use App\Models\MarketPriceRevision;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Market price rules (F11). Every write goes through here (nothing else creates or changes price rows), and so do
 * the non-trivial reads of the public price page: the latest price, yesterday's price and tomorrow's estimate.
 *
 * History rule: a new price is always a new row, and rows are never deleted. Each contributor has at most one row
 * per market + product + price type + day + session + kind (actual or estimate), the same as the unique key in the
 * database. Vegetables and fish have morning/afternoon/evening sessions; other products and estimates use "all_day".
 */
class MarketPriceService
{
    /** Rows per page on the public price page. */
    public const BOARD_PER_PAGE = 20;

    /** How many recent entries the public page shows for one product at one market. */
    public const RECENT_LIMIT = 10;

    /** F12: "what a market trades" looks at actual prices from today and the 29 days before (30 days). */
    public const TRADE_DAYS = 30;

    /** F13: "sell" ranks the highest price first, "buy" the cheapest first. */
    public const COMPARISON_MODES = ['sell', 'buy'];

    /** F13: latest prices from the last 7 days (today and the 6 days before, Dhaka) are compared as current. */
    public const COMPARISON_RECENT_DAYS = 7;

    /**
     * F13 "after transport" defaults, used until the visitor changes them: the quantity in the product's unit
     * (wholesale 100, retail 10), the goods rate (Taka per tonne per km, wholesale only) and the person's own travel
     * cost (Taka per km). Retail is for at most 20 units: more than that has no retail transport figures.
     */
    public const COMPARISON_DEFAULT_QUANTITY = '100';

    public const COMPARISON_DEFAULT_RETAIL_QUANTITY = '10';

    public const COMPARISON_RETAIL_MAX_QUANTITY = '20';

    public const COMPARISON_DEFAULT_RATE = '500';

    public const COMPARISON_DEFAULT_TRAVEL = '40';

    public const COMPARISON_MAX_QUANTITY = '1000000';

    public const COMPARISON_MAX_RATE = '10000';

    /** F14: the periods a visitor can choose, in days counting today (Dhaka). 365 is also the oldest price accepted. */
    public const TREND_PERIODS = [7, 30, 90, 365];

    public const TREND_DEFAULT_DAYS = 30;

    /**
     * "Latest first" within one day: evening, then afternoon, then morning (whole-day prices have no rival sessions).
     * Used inside SQL ORDER BY, so it is a fixed expression, never built from user input.
     */
    private const SESSION_RANK = "CASE price_session WHEN 'evening' THEN 3 WHEN 'afternoon' THEN 2 WHEN 'morning' THEN 1 ELSE 0 END";

    /**
     * F12: the product groups each market trades, judged from the actual prices contributors recorded there in the
     * last TRADE_DAYS days (Bangladesh calendar). Estimates and withdrawn entries do not count. A market with no
     * recent prices is left out: it may still trade, but nobody has recorded it. One query.
     *
     * @return array<int, list<string>> market id => groups, in MarketPrice::GROUPS order
     */
    public function groupsByMarket(): array
    {
        $since = Carbon::parse(MarketPrice::today())->subDays(self::TRADE_DAYS - 1)->toDateString();

        $traded = [];
        MarketPrice::query()
            ->where('is_estimate', false)
            ->where('price_date', '>=', $since)
            ->distinct()
            ->get(['market_id', 'item_code'])
            ->each(function (MarketPrice $price) use (&$traded) {
                $traded[$price->market_id][MarketPrice::ITEMS[$price->item_code][0]] = true;
            });

        return array_map(
            fn (array $groups) => array_values(array_filter(MarketPrice::GROUPS, fn (string $group) => isset($groups[$group]))),
            $traded,
        );
    }

    /**
     * The public price board: one row per market + product + price type that has an actual price, ordered like the
     * product list, then by market. Each row is an array:
     *  - latest:    the latest actual price (latest date, then latest session, then latest entry);
     *  - today:     the latest price if it is from today (Bangladesh calendar), otherwise null;
     *  - yesterday: yesterday's latest actual price, or null;
     *  - estimate:  the latest estimate for tomorrow, or null;
     *  - change:    today minus yesterday as an exact decimal string ("+2.50", "-1.00"), or null;
     *  - percent:   that change in percent with one decimal ("+7.1"), or null;
     *  - direction: "up", "down" or "same" when there is a change to show, otherwise null.
     * Three queries in total, whatever the page size (the latest prices, then yesterday and tomorrow for the page).
     *
     * @param  array{group?: string, item?: string, market?: int, type?: string}  $filters
     */
    public function board(array $filters): LengthAwarePaginator
    {
        $codes = MarketPrice::itemCodes();

        $page = MarketPrice::query()
            ->fromSub($this->latestPerKey($filters, estimate: false), 'market_prices')
            ->where('rn', 1)
            ->with('market')
            ->orderByRaw('FIELD(item_code, '.implode(',', array_fill(0, count($codes), '?')).')', $codes)
            ->orderBy('market_id')
            ->orderBy('price_type')
            ->paginate(self::BOARD_PER_PAGE)
            ->withQueryString();

        $marketIds = $page->getCollection()->pluck('market_id')->unique()->all();
        $itemCodes = $page->getCollection()->pluck('item_code')->unique()->all();
        $today = MarketPrice::today();
        $yesterday = $this->keyed($this->latestOn(Carbon::parse($today)->subDay()->toDateString(), false, $marketIds, $itemCodes));
        $estimates = $this->keyed($this->latestOn(MarketPrice::tomorrow(), true, $marketIds, $itemCodes));

        return $page->through(function (MarketPrice $latest) use ($today, $yesterday, $estimates) {
            $key = $this->key($latest);
            $todayPrice = $latest->price_date->toDateString() === $today ? $latest : null;
            $yesterdayPrice = $yesterday[$key] ?? null;
            [$change, $percent, $direction] = $this->change($todayPrice, $yesterdayPrice);

            return [
                'latest' => $latest,
                'today' => $todayPrice,
                'yesterday' => $yesterdayPrice,
                'estimate' => $estimates[$key] ?? null,
                'change' => $change,
                'percent' => $percent,
                'direction' => $direction,
            ];
        });
    }

    /**
     * F13: one product's latest ACTUAL price at each market, for one price type (retail and wholesale are never
     * mixed), ranked for selling (highest first) or buying (cheapest first). Read-only; two queries (the prices and
     * their markets), however many markets there are.
     *
     * "Latest" is F11's rule (latestPerKey): newest price_date, then the latest session, then the highest id.
     * Estimates and withdrawn entries never count.
     *  - If any market's latest price is from the last COMPARISON_RECENT_DAYS days, only those are ranked ("recent"
     *    is true); markets whose latest price is older are returned separately, newest first, not ranked.
     *  - If none is that recent, every market's latest price is ranked ("recent" is false), so the comparison still
     *    works; the page shows how old each price is.
     * Ties are ordered by market name, then market id, so the order never changes between visits.
     *
     * "gaps" holds, for each ranked price, its gap from the best price and its Highest/Lowest mark (comparisonGaps).
     *
     * @return array{ranked: \Illuminate\Support\Collection<int, MarketPrice>, older: \Illuminate\Support\Collection<int, MarketPrice>, recent: bool, gaps: list<array{amount: string, percent: string, best: bool, highest: bool, lowest: bool}>}
     */
    public function comparison(string $itemCode, string $priceType, string $mode): array
    {
        $latest = MarketPrice::query()
            ->fromSub($this->latestPerKey(['item' => $itemCode, 'type' => $priceType], estimate: false), 'market_prices')
            ->where('rn', 1)
            ->with('market')
            ->get()
            ->toBase();

        $since = Carbon::parse(MarketPrice::today())->subDays(self::COMPARISON_RECENT_DAYS - 1)->toDateString();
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
     * @param  \Illuminate\Support\Collection<int, MarketPrice>  $ranked
     * @return array{gaps: list<array{amount: string, percent: string, best: bool, highest: bool, lowest: bool}>}
     */
    private function comparisonGaps(\Illuminate\Support\Collection $ranked, string $mode): array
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
        return $priceType === 'retail' && BigDecimal::of($quantity)->isGreaterThan(self::COMPARISON_RETAIL_MAX_QUANTITY);
    }

    /**
     * F13 "after transport": what each ranked market is worth once transport is paid for. km is the road distance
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
     * @param  \Illuminate\Support\Collection<int, MarketPrice>  $ranked  comparison()['ranked']
     * @param  array<int, array<string, mixed>>  $routes  market id => MarketDistanceService row (km, traffic_minutes, by_road)
     * @return array{rows: list<array{km: ?string, minutes: ?int, by_road: bool, goods_cost: ?string, travel_cost: ?string, transport: ?string, total: ?string, loss: bool, best: bool}>, order: list<int>}
     */
    public function afterTransport(\Illuminate\Support\Collection $ranked, array $routes, string $quantity, string $goodsRate,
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

    /**
     * Every market + product + type with an ACTUAL price today (Dhaka): the latest one with yesterday's latest and the
     * exact change, like a board row. Estimates and withdrawn entries are not included. Two queries.
     * Used by the landing page news (HomeHighlightsService, issue #71).
     *
     * @return \Illuminate\Support\Collection<int, array{latest: MarketPrice, yesterday: ?MarketPrice, change: ?string, percent: ?string, direction: ?string}>
     */
    public function todaysPrices(): \Illuminate\Support\Collection
    {
        $today = MarketPrice::today();
        $latest = MarketPrice::query()
            ->fromSub($this->latestPerKey([], estimate: false)->whereDate('price_date', $today), 'market_prices')
            ->where('rn', 1)
            ->with('market')
            ->orderBy('id')
            ->get();

        $yesterday = $this->keyed($this->latestOn(
            Carbon::parse($today)->subDay()->toDateString(), false,
            $latest->pluck('market_id')->unique()->all(), $latest->pluck('item_code')->unique()->all(),
        ));

        return $latest->map(function (MarketPrice $price) use ($yesterday) {
            $before = $yesterday[$this->key($price)] ?? null;
            [$change, $percent, $direction] = $this->change($price, $before);

            return ['latest' => $price, 'yesterday' => $before, 'change' => $change, 'percent' => $percent, 'direction' => $direction];
        })->toBase();
    }

    /**
     * F14: one product's saved prices at one market, for one price type (retail and wholesale are never mixed), over
     * the last $days days: today and the $days - 1 days before it (Dhaka). Only ACTUAL prices: estimates and withdrawn
     * entries never count. Read-only; one query (a second one only when the period has no price).
     *
     *  - days: one entry per day that HAS a price, oldest first. Days without a price are left out, never guessed.
     *    "price" is the day's price by F11's rule: the latest session, then the highest id. "low", "high" and
     *    "entries" cover everything recorded that day, so a price that moved during the day is not hidden.
     *  - summary: worked out from those day prices (null when there are none). latest and first are day prices;
     *    change, percent and direction compare them, and are null when only one day has a price. lowest and highest
     *    are the day prices with their date (the most recent day when several are equal). average is the mean of the
     *    day prices, rounded half up to paisa: each day counts once, however many entries it has.
     *  - older: only when the period is empty, the latest price saved before it (or null), so the page can say so.
     * Exact (brick/math), never floats.
     *
     * @return array{days: \Illuminate\Support\Collection<int, array{price: MarketPrice, low: string, high: string, entries: int}>, summary: array{latest: MarketPrice, first: MarketPrice, change: ?string, percent: ?string, direction: ?string, lowest: MarketPrice, highest: MarketPrice, average: string}|null, older: ?MarketPrice}
     */
    public function trend(string $itemCode, int $marketId, string $priceType, int $days): array
    {
        $today = MarketPrice::today();
        $since = Carbon::parse($today)->subDays($days - 1)->toDateString();

        $saved = fn () => MarketPrice::query()
            ->where('market_id', $marketId)
            ->where('item_code', $itemCode)
            ->where('price_type', $priceType)
            ->where('is_estimate', false);

        $numbered = $saved()
            ->select('market_prices.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY price_date ORDER BY '.self::SESSION_RANK.' DESC, id DESC) AS rn')
            ->selectRaw('MIN(unit_price) OVER (PARTITION BY price_date) AS day_low')
            ->selectRaw('MAX(unit_price) OVER (PARTITION BY price_date) AS day_high')
            ->selectRaw('COUNT(*) OVER (PARTITION BY price_date) AS day_entries')
            ->whereBetween('price_date', [$since, $today]);

        $prices = MarketPrice::query()->fromSub($numbered, 'market_prices')->where('rn', 1)->orderBy('price_date')->get()->toBase();

        if ($prices->isEmpty()) {
            $older = $saved()->where('price_date', '<', $since)
                ->orderByDesc('price_date')->orderByRaw(self::SESSION_RANK.' DESC')->orderByDesc('id')->first();

            return ['days' => $prices, 'summary' => null, 'older' => $older];
        }

        return [
            'days' => $prices->map(fn (MarketPrice $price) => [
                'price' => $price,
                'low' => (string) $price->getAttribute('day_low'),
                'high' => (string) $price->getAttribute('day_high'),
                'entries' => (int) $price->getAttribute('day_entries'),
            ]),
            'summary' => $this->trendSummary($prices),
            'older' => null,
        ];
    }

    /**
     * The summary of trend(), from the day prices (oldest first, at least one).
     *
     * @param  \Illuminate\Support\Collection<int, MarketPrice>  $prices
     * @return array{latest: MarketPrice, first: MarketPrice, change: ?string, percent: ?string, direction: ?string, lowest: MarketPrice, highest: MarketPrice, average: string}
     */
    private function trendSummary(\Illuminate\Support\Collection $prices): array
    {
        $amount = fn (MarketPrice $price) => BigDecimal::of((string) $price->unit_price);
        $lowest = $highest = $latest = $prices->last();
        $total = BigDecimal::zero();

        // Newest first, so equal prices keep the most recent day.
        foreach ($prices->reverse() as $price) {
            $total = $total->plus($amount($price));
            $lowest = $amount($price)->isLessThan($amount($lowest)) ? $price : $lowest;
            $highest = $amount($price)->isGreaterThan($amount($highest)) ? $price : $highest;
        }

        [$change, $percent, $direction] = $this->change($latest, $prices->count() > 1 ? $prices->first() : null);

        return [
            'latest' => $latest,
            'first' => $prices->first(),
            'change' => $change,
            'percent' => $percent,
            'direction' => $direction,
            'lowest' => $lowest,
            'highest' => $highest,
            'average' => (string) $total->dividedBy($prices->count(), 2, RoundingMode::HalfUp),
        ];
    }

    /**
     * The recent entries for one product at one market, newest first: actual prices of both types and estimates
     * (marked). Shows that history is kept; charts and time periods are F14's.
     *
     * @return Collection<int, MarketPrice>
     */
    public function recent(int $marketId, string $itemCode): Collection
    {
        return MarketPrice::query()
            ->where('market_id', $marketId)
            ->where('item_code', $itemCode)
            ->orderByDesc('price_date')
            ->orderByRaw(self::SESSION_RANK.' DESC')
            ->orderByDesc('id')
            ->limit(self::RECENT_LIMIT)
            ->get();
    }

    /**
     * Every price row numbered within its market + product + type, latest first, so rn = 1 is the latest.
     * ROW_NUMBER() is a MySQL 8 window function: one pass, no query per row.
     */
    private function latestPerKey(array $filters, bool $estimate): Builder
    {
        return MarketPrice::query()
            ->select('market_prices.*')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY market_id, item_code, price_type ORDER BY price_date DESC, '
                .self::SESSION_RANK.' DESC, id DESC) AS rn')
            ->where('is_estimate', $estimate)
            ->when($filters['group'] ?? null, fn (Builder $query, string $group) => $query->whereIn('item_code',
                array_keys(array_filter(MarketPrice::ITEMS, fn (array $meta) => $meta[0] === $group))))
            ->when($filters['item'] ?? null, fn (Builder $query, string $item) => $query->where('item_code', $item))
            ->when($filters['market'] ?? null, fn (Builder $query, int $market) => $query->where('market_id', $market))
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('price_type', $type));
    }

    /** @return Collection<int, MarketPrice> the latest price per market + product + type on one date */
    private function latestOn(string $date, bool $estimate, array $marketIds, array $itemCodes): Collection
    {
        if ($marketIds === []) {
            return new Collection;
        }

        $ranked = $this->latestPerKey([], $estimate)
            ->whereDate('price_date', $date)
            ->whereIn('market_id', $marketIds)
            ->whereIn('item_code', $itemCodes);

        return MarketPrice::query()->fromSub($ranked, 'market_prices')->where('rn', 1)->get();
    }

    /** @return array<string, MarketPrice> */
    private function keyed(Collection $prices): array
    {
        return $prices->keyBy(fn (MarketPrice $price) => $this->key($price))->all();
    }

    private function key(MarketPrice $price): string
    {
        return $price->market_id.'|'.$price->item_code.'|'.$price->price_type;
    }

    /**
     * Today minus yesterday, exactly (brick/math, never floats), and the change in percent rounded half up to one decimal.
     * F14 uses it too, for the latest day minus the first day of a period.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string} change, percent, direction
     */
    private function change(?MarketPrice $today, ?MarketPrice $yesterday): array
    {
        if ($today === null || $yesterday === null) {
            return [null, null, null];
        }

        $now = BigDecimal::of((string) $today->unit_price);
        $before = BigDecimal::of((string) $yesterday->unit_price);
        $difference = $now->minus($before);
        $percent = $difference->multipliedBy(100)->dividedBy($before, 1, RoundingMode::HalfUp);
        $sign = fn (BigDecimal $number) => $number->isPositive() ? '+'.$number : (string) $number;

        $direction = $difference->isPositive() ? 'up' : ($difference->isNegative() ? 'down' : 'same');

        return [$sign($difference->toScale(2)), $sign($percent), $direction];
    }

    /**
     * Record one price observation. Returns the row and whether THIS request created it.
     *
     * If the contributor already recorded that market + product + type + day + session + kind:
     * - with the same price: it is the same form sent twice (double tap, retry on a slow connection) -> the existing
     *   row is returned and nothing is added;
     * - with a different price: refused with a form error. Changing a recorded price is a correction (logged), not a
     *   second entry for the same session.
     *
     * @param  array<string, mixed>  $fields  validated MarketPrice fields
     * @return array{0: MarketPrice, 1: bool}
     */
    public function record(User $contributor, array $fields): array
    {
        $existing = $this->findSameSession($contributor, $fields);
        if ($existing) {
            return [$this->sameOrRefuse($existing, $fields), false];
        }

        try {
            $price = new MarketPrice($fields);
            $price->contributor_id = $contributor->id;
            $price->version = 1;
            $price->save();
        } catch (UniqueConstraintViolationException $e) {
            // Two identical requests raced past the check above; the database let only one win.
            $winner = $this->findSameSession($contributor, $fields);
            if ($winner) {
                return [$this->sameOrRefuse($winner, $fields), false];
            }

            throw $e; // a different unique rule failed: a real error, not a duplicate
        }

        return [$price, true];
    }

    /**
     * Correct the price and/or note of an entry. The values being replaced are stored in market_price_revisions with
     * the reason, in the same transaction, so every value that was ever public stays on record.
     * The row is locked and its version compared: a correction from an old tab is refused (409), never applied.
     *
     * @param  array{unit_price: string, note: ?string}  $correction
     */
    public function correct(MarketPrice $price, int $version, array $correction, string $reason, User $contributor, array $submitted = []): MarketPrice
    {
        return DB::transaction(function () use ($price, $version, $correction, $reason, $contributor, $submitted) {
            $locked = $this->lockCurrent($price, $version, $submitted);

            $samePrice = BigDecimal::of((string) $locked->unit_price)->isEqualTo($correction['unit_price']);
            if ($samePrice && $locked->note === $correction['note']) {
                throw ValidationException::withMessages(['unit_price' => __('Nothing changed. Change the price or the note, or cancel.')]);
            }

            $revision = new MarketPriceRevision([
                'old_unit_price' => $locked->unit_price,
                'old_note' => $locked->note,
                'reason' => $reason,
            ]);
            $revision->revised_by = $contributor->id; // set by the server, never by the form
            $locked->revisions()->save($revision);

            $locked->fill($correction);
            $locked->version = $locked->version + 1;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Withdraw an entry: it disappears from the public page and the contributor's list, but the row stays in the
     * database (soft delete) with the reason. Its slot is freed, so the right price can be recorded again.
     */
    public function withdraw(MarketPrice $price, int $version, string $reason): void
    {
        DB::transaction(function () use ($price, $version, $reason) {
            $locked = $this->lockCurrent($price, $version);
            $locked->withdrawal_reason = $reason;
            $locked->version = $locked->version + 1;
            $locked->deleted_at = $locked->freshTimestamp();
            $locked->save();
        });
    }

    /**
     * Lock the entry until the transaction ends, and make sure the contributor's page is not out of date.
     * An entry withdrawn meanwhile is "not found" (404); a changed one is a conflict (409).
     */
    private function lockCurrent(MarketPrice $price, int $version, array $submitted = []): MarketPrice
    {
        $locked = MarketPrice::query()->whereKey($price->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->version !== $version) {
            throw new MarketPriceConflictException($locked, $submitted);
        }

        return $locked;
    }

    private function findSameSession(User $contributor, array $fields): ?MarketPrice
    {
        return MarketPrice::query()
            ->recordedBy($contributor)
            ->where('market_id', $fields['market_id'])
            ->where('item_code', $fields['item_code'])
            ->where('price_type', $fields['price_type'])
            ->whereDate('price_date', $fields['price_date'])
            ->where('price_session', $fields['price_session'])
            ->where('is_estimate', $fields['is_estimate']) // an estimate and the actual price for the same day are different entries
            ->first();
    }

    /** The same price again is a resent form; a different price for the same session is refused. */
    private function sameOrRefuse(MarketPrice $existing, array $fields): MarketPrice
    {
        if (BigDecimal::of((string) $existing->unit_price)->isEqualTo((string) $fields['unit_price'])) {
            return $existing;
        }

        throw ValidationException::withMessages([
            'unit_price' => __('You already recorded this product at this market for that time (৳ :price per :unit). To change it, correct that entry instead of adding a second one.', [
                'price' => $existing->unit_price,
                'unit' => $existing->unitLabel(),
            ]),
        ]);
    }
}
