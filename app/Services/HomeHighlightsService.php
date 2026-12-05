<?php

namespace App\Services;

use App\Models\CropListing;
use App\Models\FarmJob;
use App\Models\MarketPrice;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "আজ বাজারে" (Today in the markets): short, playful news items for the landing page slider, built only from real
 * data (issue #71). Each item links to the page behind it. An item whose data does not exist today is left out,
 * so nothing is ever invented; with no data at all the list is empty.
 *
 * From today's ACTUAL RETAIL F11 prices (Dhaka date; estimates and withdrawn entries never count as prices):
 *  - king:     the highest price per kg today (only per-kg products, so a litre or a dozen is never compared with a kg);
 *  - cheapest: the product priced at the most markets today (at least 2), and its cheapest market;
 *  - change:   the biggest rise or fall since yesterday at the same market, at least CHANGE_MIN_PERCENT;
 *  - estimate: the latest retail estimate for tomorrow, labelled as a guess, not a price.
 * And from live data: crop lots published today on the marketplace (otherwise all lots for sale), and open farm jobs.
 */
class HomeHighlightsService
{
    /** A change smaller than this (in percent, either way) is not news. */
    public const CHANGE_MIN_PERCENT = 5;

    public function __construct(private readonly MarketPriceService $prices) {}

    /**
     * @return list<array{kind: string, icon: string, tone: string, badge: string, headline: string, detail: string,
     *     meta: ?string, price: ?string, unit: ?string, href: string, more: string}>
     */
    public function forToday(): array
    {
        $retail = $this->prices->todaysPrices()->filter(fn (array $row) => $row['latest']->price_type === 'retail')->values();

        return array_values(array_filter([
            $this->king($retail),
            $this->cheapest($retail),
            $this->biggestChange($retail),
            $this->tomorrowsGuess(),
            $this->cropLots(),
            $this->farmJobs(),
        ]));
    }

    /** @param  Collection<int, array<string, mixed>>  $retail */
    private function king(Collection $retail): ?array
    {
        $top = $retail->map(fn (array $row) => $row['latest'])
            ->filter(fn (MarketPrice $price) => $price->unit() === 'kg')
            ->reduce(fn (?MarketPrice $best, MarketPrice $price) => $best === null
                || BigDecimal::of((string) $price->unit_price)->isGreaterThan((string) $best->unit_price) ? $price : $best);

        if ($top === null) {
            return null;
        }

        return $this->priceItem('king', 'hand-coins', 'harvest', $top,
            __(':item is king today at :market!', ['item' => $top->itemName(), 'market' => $top->market->displayName()]),
            __('The most expensive product per kg recorded today.'));
    }

    /** @param  Collection<int, array<string, mixed>>  $retail */
    private function cheapest(Collection $retail): ?array
    {
        $byItem = $retail->map(fn (array $row) => $row['latest'])->groupBy('item_code')->filter(fn (Collection $prices) => $prices->count() >= 2);
        if ($byItem->isEmpty()) {
            return null;
        }

        // The product with prices at the most markets; a tie goes to the product listed first in F11.
        $order = array_flip(MarketPrice::itemCodes());
        $prices = $byItem->sortBy([fn ($a, $b) => $b->count() <=> $a->count(), fn ($a, $b) => $order[$a->first()->item_code] <=> $order[$b->first()->item_code]])->first();
        $cheapest = $prices->reduce(fn (?MarketPrice $best, MarketPrice $price) => $best === null
            || BigDecimal::of((string) $price->unit_price)->isLessThan((string) $best->unit_price) ? $price : $best);

        return $this->priceItem('cheapest', 'scale', 'accent', $cheapest,
            __('Cheapest :item today: :market', ['item' => $cheapest->itemName(), 'market' => $cheapest->market->displayName()]),
            __('The lowest of :count markets with a price for it today.', ['count' => CropListing::localiseDigits((string) $prices->count())]),
            route('market-prices.index', ['item' => $cheapest->item_code]));
    }

    /** @param  Collection<int, array<string, mixed>>  $retail */
    private function biggestChange(Collection $retail): ?array
    {
        $row = $retail->filter(fn (array $row) => $row['percent'] !== null
            && BigDecimal::of($row['percent'])->abs()->isGreaterThanOrEqualTo(self::CHANGE_MIN_PERCENT))
            ->sort(fn (array $a, array $b) => BigDecimal::of($b['percent'])->abs()->compareTo(BigDecimal::of($a['percent'])->abs()))
            ->first();

        if ($row === null) {
            return null;
        }

        $price = $row['latest'];
        $percent = CropListing::localiseDigits(CropListing::trimDecimal((string) BigDecimal::of($row['percent'])->abs()));
        $values = ['item' => $price->itemName(), 'percent' => $percent, 'market' => $price->market->displayName()];

        return $row['direction'] === 'up'
            ? $this->priceItem('change', 'trending-up', 'danger', $price, __(':item is on fire: up :percent% since yesterday at :market!', $values), __('Today’s price, compared with yesterday’s at the same market.'))
            : $this->priceItem('change', 'chart-line', 'success', $price, __('Good news for buyers: :item is down :percent% at :market', $values), __('Today’s price, compared with yesterday’s at the same market.'));
    }

    private function tomorrowsGuess(): ?array
    {
        $estimate = MarketPrice::query()
            ->where('is_estimate', true)
            ->where('price_type', 'retail')
            ->whereDate('price_date', MarketPrice::tomorrow())
            ->with('market')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($estimate === null) {
            return null;
        }

        return $this->priceItem('estimate', 'clock', 'earth', $estimate,
            __('Tomorrow’s guess: :item at :market', ['item' => $estimate->itemName(), 'market' => $estimate->market->displayName()]),
            __('A contributor’s estimate for tomorrow, not a price yet.'), null, __('Tomorrow’s estimate'));
    }

    private function cropLots(): ?array
    {
        $startOfDay = Carbon::now(MarketPrice::TIMEZONE)->startOfDay()->utc();
        $today = CropListing::query()->published()->where('published_at', '>=', $startOfDay)->count();
        $forSale = $today > 0 ? $today : CropListing::query()->published()->count();
        if ($forSale === 0) {
            return null;
        }

        $count = CropListing::localiseDigits((string) $forSale);

        return $this->countItem('listings', 'wheat', 'harvest', __('Marketplace'),
            $today > 0
                ? trans_choice(':count new crop lot in the marketplace today|:count new crop lots in the marketplace today', $forSale, ['count' => $count])
                : trans_choice(':count crop lot for sale right now|:count crop lots for sale right now', $forSale, ['count' => $count]),
            __('Sold directly by farmers, with photos of the actual crop.'),
            route('marketplace.index'), __('Browse crops'));
    }

    private function farmJobs(): ?array
    {
        $open = FarmJob::query()->available()->count();
        if ($open === 0) {
            return null;
        }

        return $this->countItem('jobs', 'tractor', 'earth', __('Farm jobs'),
            trans_choice(':count farm job is open|:count farm jobs are open', $open, ['count' => CropListing::localiseDigits((string) $open)]),
            __('Work near you, with the wage agreed before you start.'),
            route('jobs.index'), __('See the jobs'));
    }

    private function priceItem(string $kind, string $icon, string $tone, MarketPrice $price, string $headline, string $detail, ?string $href = null, ?string $badge = null): array
    {
        return [
            'kind' => $kind,
            'icon' => $icon,
            'tone' => $tone,
            'badge' => $badge ?? __('Today’s prices'),
            'headline' => $headline,
            'detail' => $detail,
            'meta' => $price->market->displayName().' · '.$price->priceDateForDisplay(),
            'price' => (string) $price->unit_price,
            'unit' => $price->unitLabel(),
            'href' => $href ?? route('market-prices.index', ['item' => $price->item_code, 'market' => $price->market_id]),
            'more' => __('See the prices'),
        ];
    }

    private function countItem(string $kind, string $icon, string $tone, string $badge, string $headline, string $detail, string $href, string $more): array
    {
        return [
            'kind' => $kind, 'icon' => $icon, 'tone' => $tone, 'badge' => $badge, 'headline' => $headline, 'detail' => $detail,
            'meta' => null, 'price' => null, 'unit' => null, 'href' => $href, 'more' => $more,
        ];
    }
}
