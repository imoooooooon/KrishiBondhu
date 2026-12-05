<?php

namespace Tests\Feature\Markets;

use App\Models\MarketPrice;
use App\Services\MarketPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * F12 slice 2: what each market trades, judged from the actual F11 prices recorded there in the last 30 days
 * (today and the 29 days before). Estimates and withdrawn entries do not count. The "Markets that trade" filter
 * keeps only the markets with that product group, on the list, the nearby list and the map.
 */
class MarketTradesTest extends TestCase
{
    use MarketDistanceHelpers, RefreshDatabase;

    private function priceAt(string $market, string $item, int $daysAgo = 0, array $attributes = []): MarketPrice
    {
        $session = MarketPrice::changesDuringDay($item) ? 'morning' : MarketPrice::DAY_SESSION;

        return MarketPrice::factory()->for($this->market($market))->create($attributes + [
            'item_code' => $item,
            'price_session' => $session,
            'price_date' => Carbon::parse(MarketPrice::today())->subDays($daysAgo)->toDateString(),
        ]);
    }

    public function test_groups_come_from_actual_prices_of_the_last_30_days(): void
    {
        $this->priceAt('Kawran Bazar', 'potato');
        $this->priceAt('Kawran Bazar', 'fish_rui', 29); // the 30th day counts
        $this->priceAt('Kawran Bazar', 'beef', 30); // one day too old
        $this->priceAt('Kawran Bazar', 'milk_cow', 0, ['price_date' => MarketPrice::tomorrow(), 'is_estimate' => true]); // an estimate
        $this->priceAt('Kawran Bazar', 'oil_mustard', 0, ['deleted_at' => now(), 'withdrawal_reason' => 'Wrong market']); // withdrawn
        $this->priceAt('Khatunganj', 'rice_coarse', 3);
        $this->priceAt('Khatunganj', 'lentil', 1); // same group twice: listed once

        $traded = app(MarketPriceService::class)->groupsByMarket();

        $this->assertSame(['vegetable', 'fish'], $traded[$this->market('Kawran Bazar')->id]);
        $this->assertSame(['grain'], $traded[$this->market('Khatunganj')->id]);
        $this->assertArrayNotHasKey($this->market('Shaheb Bazar')->id, $traded, 'no recent prices: left out');
    }

    public function test_the_list_shows_what_each_market_trades_and_filters_by_group(): void
    {
        Http::fake();
        $this->priceAt('Kawran Bazar', 'potato');
        $this->priceAt('Kawran Bazar', 'fish_hilsa');
        $this->priceAt('Khatunganj', 'rice_coarse');

        $this->get(route('markets.index'))
            ->assertOk()
            ->assertSee('Tejgaon, Dhaka · Vegetables, Fish')
            ->assertSee('Kotwali, Chattogram · Grains and pulses')
            ->assertSee('Under each market: the products with prices recorded there in the last 30 days.');

        $this->get(route('markets.index', ['group' => 'fish']))
            ->assertOk()
            ->assertSee('Kawran Bazar')
            ->assertDontSee('Khatunganj')
            ->assertDontSee('Shaheb Bazar');

        Http::assertNothingSent();
    }

    public function test_the_nearby_list_routes_only_the_markets_that_trade_the_group(): void
    {
        $this->priceAt('Kawran Bazar', 'fish_rui');
        $this->priceAt('Reazuddin Bazar', 'fish_hilsa');
        $this->fakeServices(['Kawran Bazar' => [9.0, 12], 'Reazuddin Bazar' => [250.0, 300]]);

        $this->get(route('markets.index', self::GULSHAN + ['place' => 'Gulshan', 'group' => 'fish']))
            ->assertOk()
            ->assertSeeInOrder(['Kawran Bazar', 'Reazuddin Bazar'])
            ->assertDontSee('Shyambazar')
            ->assertSee('<option value="fish" selected', false);

        $path = parse_url($this->osrmRequests()[0][0]->url(), PHP_URL_PATH);
        $this->assertCount(3, explode(';', $path), 'the visitor and the 2 fish markets');
    }

    public function test_no_market_trading_the_group_is_explained(): void
    {
        $this->fakeServices();

        $this->get(route('markets.index', self::GULSHAN + ['place' => 'Gulshan', 'group' => 'dairy']))
            ->assertOk()
            ->assertSee('No market with Milk prices')
            ->assertSee('Show all markets');

        $this->assertCount(0, $this->osrmRequests(), 'nothing to route');
    }

    public function test_the_market_page_lists_its_recent_product_groups_with_links_to_their_prices(): void
    {
        $this->priceAt('Kawran Bazar', 'potato');
        $kawran = $this->market('Kawran Bazar');

        $this->get(route('markets.show', $kawran))
            ->assertOk()
            ->assertSee('Prices recorded here in the last 30 days')
            ->assertSee(e(route('market-prices.index', ['market' => $kawran->id, 'group' => 'vegetable'])), false);

        $this->get(route('markets.show', $this->market('Shaheb Bazar')))
            ->assertOk()
            ->assertSee('No prices have been recorded here in the last 30 days.');
    }

    public function test_an_unknown_group_is_refused(): void
    {
        $this->get(route('markets.index', ['group' => 'gold']))->assertSessionHasErrors('group');
        $this->get(route('markets.map', ['group' => 'gold']))->assertSessionHasErrors('group');
    }

    public function test_finding_what_markets_trade_takes_one_query(): void
    {
        foreach (['Kawran Bazar', 'Khatunganj', 'Shaheb Bazar'] as $market) {
            $this->priceAt($market, 'potato');
            $this->priceAt($market, 'fish_rui');
        }

        DB::enableQueryLog();
        app(MarketPriceService::class)->groupsByMarket();
        $this->assertCount(1, DB::getQueryLog());
    }
}
