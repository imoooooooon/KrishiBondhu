<?php

namespace Tests\Feature\MarketPrices;

use App\Models\MarketPrice;
use App\Services\MarketPriceService;
use App\Services\PriceTrendChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F14: the trend chart draws exactly the saved day prices, breaks over long gaps, and the links that lead to it. */
class PriceTrendChartTest extends TestCase
{
    use MarketPriceHelpers, RefreshDatabase;

    private function price(int $daysAgo, string $unitPrice, array $extra = []): MarketPrice
    {
        return MarketPrice::factory()->create($extra + [
            'market_id' => $this->kawranBazar()->id,
            'price_type' => 'wholesale',
            'unit_price' => $unitPrice,
            'price_date' => $this->daysFromToday(-$daysAgo),
        ]);
    }

    private function chart(int $days = 30): ?array
    {
        $trend = app(MarketPriceService::class)->trend('potato', $this->kawranBazar()->id, 'wholesale', $days);

        return app(PriceTrendChart::class)->build($trend, $days);
    }

    private function page(array $query = [])
    {
        return $this->get(route('market-prices.trends', $query + ['item' => 'potato', 'market' => $this->kawranBazar()->id]));
    }

    public function test_the_chart_draws_the_same_prices_as_the_table_and_nothing_else(): void
    {
        $this->price(6, '20.00');
        $this->price(3, '40.00');
        $this->price(0, '30.00');

        $chart = $this->chart(7);

        $this->assertSame(['20.00', '40.00', '30.00'], array_map(fn (array $point) => $point['price']->unit_price, $chart['points']));
        $this->assertSame(['lowest', 'highest', null], array_column($chart['points'], 'mark'));
        $this->assertSame([1.5, 50.0, 98.5], array_column($chart['points'], 'x'), 'the whole period, left to right');

        [$low, $high, $middle] = array_column($chart['points'], 'y');
        $this->assertGreaterThan($high, $low, 'a higher price is nearer the top');
        $this->assertEqualsWithDelta(($low + $high) / 2, $middle, 0.1);

        $html = $this->page(['days' => 7])->assertOk()->assertSee('role="img"', false)->assertSee('৳ 40.00 /kg')->getContent();
        $this->assertSame(3, substr_count($html, 'trend-chart__readout'));
        $this->assertSame(1, substr_count($html, 'trend-chart__dot--highest'));
        $this->assertSame(1, substr_count($html, 'trend-chart__dot--lowest'));
    }

    public function test_the_line_joins_over_seven_missing_days_and_breaks_over_eight(): void
    {
        $this->price(20, '30.00');
        $this->price(12, '31.00'); // 7 days between without a price
        $this->assertCount(1, $this->chart()['lines']);
        $this->assertFalse($this->chart()['broken']);
        $this->page()->assertDontSee('The line breaks where');

        $this->price(3, '32.00'); // 8 days between without a price
        $this->assertCount(1, $this->chart()['lines']);
        $this->assertTrue($this->chart()['broken']);
        $this->page()->assertSee('The line breaks where more than 7 days in a row have no price.');
    }

    public function test_the_scale_has_round_prices_around_the_lowest_and_highest(): void
    {
        $this->price(2, '23.00');
        $this->price(0, '32.00');

        $this->assertSame(['৳ 20', '৳ 25', '৳ 30', '৳ 35'], array_column($this->chart()['ticks'], 'label'));
        $this->assertFalse($this->chart()['from_zero']);
        $this->page()->assertSee('The price scale does not start at 0');
    }

    public function test_cheap_expensive_and_unchanged_prices_all_fit_on_the_scale(): void
    {
        foreach ([['0.01', '0.02'], ['0.50', '9.75'], ['30.00', '30.00'], ['1380.00', '1500.00'], ['1.00', '100000.00']] as $i => [$from, $to]) {
            MarketPrice::query()->forceDelete();
            $this->price(1, $from);
            $this->price(0, $to);

            $chart = $this->chart();
            $tickRows = array_column($chart['ticks'], 'y');
            foreach ($chart['points'] as $point) {
                $this->assertGreaterThanOrEqual(min($tickRows), $point['y'], "case $i");
                $this->assertLessThanOrEqual(max($tickRows), $point['y'], "case $i");
            }
            $this->assertGreaterThanOrEqual(3, count($tickRows), "case $i");
            $this->assertLessThanOrEqual(7, count($tickRows), "case $i");
            $this->assertCount(count($tickRows), array_unique(array_column($chart['ticks'], 'label')), "case $i: no label twice");
        }
    }

    public function test_an_unchanged_price_marks_no_lowest_or_highest(): void
    {
        $this->price(1, '30.00');
        $this->price(0, '30.00');

        $this->assertSame([null, null], array_column($this->chart()['points'], 'mark'));
    }

    public function test_a_long_period_keeps_dots_only_where_they_help(): void
    {
        $this->price(60, '30.00'); // alone: without a dot it would be invisible
        foreach (['31.00', '35.00', '33.00', '28.00', '32.00', '33.00'] as $i => $unitPrice) {
            $this->price(5 - $i, $unitPrice);
        }

        // The single day, the highest, the lowest and the latest keep a dot.
        $this->assertSame([true, false, true, false, true, false, true], array_column($this->chart(90)['points'], 'dot'));
    }

    public function test_one_day_or_none_has_no_chart(): void
    {
        $this->assertNull($this->chart());
        $this->page()->assertOk()->assertDontSee('trend-chart');

        $this->price(1, '30.00');
        $this->assertNull($this->chart());
        $this->page()->assertOk()->assertDontSee('trend-chart__plot', false);
    }

    public function test_the_chart_is_in_bangla_with_bangla_digits(): void
    {
        $this->price(2, '23.00');
        $this->price(0, '32.00');

        $this->withSession(['locale' => 'bn'])->page()->assertOk()
            ->assertSee('৳ ২৫')->assertSee('৳ ৩২.০০ /কেজি')->assertSee('দামের স্কেল ০ থেকে শুরু নয়');
    }

    public function test_the_price_board_and_the_comparison_link_to_the_trend(): void
    {
        $this->price(0, '30.00');
        $link = route('market-prices.trends', ['item' => 'potato', 'market' => $this->kawranBazar()->id, 'type' => 'wholesale']);

        $this->get(route('market-prices.index'))->assertOk()->assertSee($link)
            ->assertSee('Price trends')->assertDontSee('Price trends will come later');
        $this->get(route('market-prices.compare', ['item' => 'potato', 'mode' => 'sell']))->assertOk()->assertSee($link);
    }
}
