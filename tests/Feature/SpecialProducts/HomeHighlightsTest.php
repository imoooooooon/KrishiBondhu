<?php

namespace Tests\Feature\SpecialProducts;

use App\Models\CropListing;
use App\Models\FarmJob;
use App\Models\Market;
use App\Models\MarketPrice;
use App\Models\SpecialProduct;
use App\Services\HomeHighlightsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Issue #71: "আজ বাজারে" (Today in the markets) items on the landing page slider. Each comes from real data and links
 * to the page behind it; an item without data today is left out.
 */
class HomeHighlightsTest extends TestCase
{
    use RefreshDatabase, SpecialProductHelpers;

    private function market(string $name): Market
    {
        return Market::where('name', $name)->firstOrFail();
    }

    private function price(string $market, string $item, string $unitPrice, array $extra = []): MarketPrice
    {
        // Products with one price a day (oil, rice …) use the "all_day" session; the database checks it.
        $session = MarketPrice::changesDuringDay($item) ? 'morning' : MarketPrice::DAY_SESSION;

        return MarketPrice::factory()->for($this->market($market))
            ->create(['item_code' => $item, 'unit_price' => $unitPrice, 'price_session' => $session] + $extra);
    }

    private function yesterday(): string
    {
        return Carbon::parse(MarketPrice::today())->subDay()->toDateString();
    }

    /** @return array<string, array<string, mixed>> kind => item */
    private function items(): array
    {
        return collect(app(HomeHighlightsService::class)->forToday())->keyBy('kind')->all();
    }

    public function test_with_no_data_there_are_no_items_and_no_slider(): void
    {
        // Only old prices, an estimate for tomorrow that is wholesale, a closed job and a hidden lot: none is today's news.
        $this->price('Kawran Bazar', 'fish_hilsa', '1400.00', ['price_date' => $this->yesterday()]);
        MarketPrice::factory()->estimate()->create(['price_type' => 'wholesale']);
        FarmJob::factory()->closed()->create();
        CropListing::factory()->state(['status' => CropListing::STATUS_UNPUBLISHED, 'published_at' => null])->create();

        $this->assertSame([], app(HomeHighlightsService::class)->forToday());
        $this->get(route('home'))->assertOk()->assertDontSee('data-news-slider', false);
    }

    public function test_the_king_is_the_most_expensive_retail_price_per_kg_today(): void
    {
        $this->price('Kawran Bazar', 'fish_hilsa', '1400.00');
        $this->price('Jatrabari', 'potato', '30.00');
        $this->price('Kawran Bazar', 'oil_mustard', '9000.00');                           // per litre: not compared with kg
        $this->price('Jatrabari', 'fish_prawn', '2000.00', ['price_type' => 'wholesale']); // wholesale: not counted
        MarketPrice::factory()->for($this->market('Jatrabari'))->estimate()->create(['item_code' => 'beef', 'unit_price' => '5000.00']);

        $king = $this->items()['king'];

        $this->assertSame('Hilsa (fish) is king today at Kawran Bazar!', $king['headline']);
        $this->assertSame('1400.00', $king['price']);
        $this->assertSame(route('market-prices.index', ['item' => 'fish_hilsa', 'market' => $this->market('Kawran Bazar')->id]), $king['href']);
    }

    public function test_the_cheapest_market_for_the_most_priced_product_today(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '28.00');
        $this->price('Mohasthan Hat', 'potato', '22.00');
        $this->price('Kawran Bazar', 'onion', '60.00');
        $this->price('Jatrabari', 'onion', '55.00');

        $cheapest = $this->items()['cheapest'];

        $this->assertSame('Cheapest Potato today: Mohasthan Hat', $cheapest['headline']);
        $this->assertSame('The lowest of 3 markets with a price for it today.', $cheapest['detail']);
        $this->assertSame('22.00', $cheapest['price']);
        $this->assertSame(route('market-prices.index', ['item' => 'potato']), $cheapest['href']);
    }

    public function test_a_product_priced_at_only_one_market_has_no_cheapest_item(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00');

        $this->assertArrayNotHasKey('cheapest', $this->items());
    }

    public function test_the_biggest_change_since_yesterday_at_the_same_market(): void
    {
        $this->price('Kawran Bazar', 'green_chilli', '100.00', ['price_date' => $this->yesterday()]);
        $this->price('Kawran Bazar', 'green_chilli', '120.00');  // +20%
        $this->price('Jatrabari', 'onion', '100.00', ['price_date' => $this->yesterday()]);
        $this->price('Jatrabari', 'onion', '90.00');              // −10%

        $change = $this->items()['change'];

        $this->assertSame('Green chilli is on fire: up 20% since yesterday at Kawran Bazar!', $change['headline']);
        $this->assertSame('120.00', $change['price']);
    }

    public function test_a_big_fall_is_good_news_for_buyers_and_a_small_change_is_not_news(): void
    {
        $this->price('Jatrabari', 'onion', '100.00', ['price_date' => $this->yesterday()]);
        $this->price('Jatrabari', 'onion', '87.50');               // −12.5%
        $this->price('Kawran Bazar', 'potato', '100.00', ['price_date' => $this->yesterday()]);
        $this->price('Kawran Bazar', 'potato', '104.00');          // +4%: below 5%

        $this->assertSame('Good news for buyers: Onion is down 12.5% at Jatrabari', $this->items()['change']['headline']);

        // Withdrawn prices (soft deleted with a reason) never count.
        MarketPrice::query()->where('item_code', 'onion')->update(['withdrawal_reason' => 'Wrong market.', 'deleted_at' => now()]);
        $this->assertArrayNotHasKey('change', $this->items());
    }

    public function test_tomorrows_guess_is_a_retail_estimate_labelled_as_a_guess(): void
    {
        MarketPrice::factory()->for($this->market('Kawran Bazar'))->estimate()->create(['item_code' => 'potato', 'unit_price' => '30.00']);

        $guess = $this->items()['estimate'];

        $this->assertSame('Tomorrow’s guess: Potato at Kawran Bazar', $guess['headline']);
        $this->assertSame('Tomorrow’s estimate', $guess['badge']);
        $this->assertSame('30.00', $guess['price']);
    }

    public function test_new_crop_lots_today_or_else_all_lots_for_sale_and_open_jobs(): void
    {
        CropListing::factory()->count(2)->create(['published_at' => now()->subDays(3)]);
        FarmJob::factory()->count(3)->create();
        FarmJob::factory()->closed()->create();

        $items = $this->items();
        $this->assertSame('2 crop lots for sale right now', $items['listings']['headline']);
        $this->assertSame(route('marketplace.index'), $items['listings']['href']);
        $this->assertSame('3 farm jobs are open', $items['jobs']['headline']);
        $this->assertSame(route('jobs.index'), $items['jobs']['href']);

        CropListing::factory()->create();
        $this->assertSame('1 new crop lot in the marketplace today', $this->items()['listings']['headline']);
    }

    public function test_highlights_slide_after_the_breaking_news_with_bangla_text(): void
    {
        SpecialProduct::factory()->for($this->mawaGhat())->create(['title' => 'মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!']);
        $this->price('Kawran Bazar', 'fish_hilsa', '1400.00');

        $this->get(route('home'))->assertOk()
            ->assertSeeInOrder(['Today in the markets', 'মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!', 'Hilsa (fish) is king today at Kawran Bazar!'])
            ->assertSee('2 of 2');

        $this->withSession(['locale' => 'bn'])->get(route('home'))->assertOk()
            ->assertSee('আজ বাজারে')->assertSee('আজকের রাজা ইলিশ (মাছ), কারওয়ান বাজার-এ!')->assertSee('১,৪০০');
    }

    public function test_highlights_alone_show_the_slider(): void
    {
        FarmJob::factory()->create();

        $this->get(route('home'))->assertOk()->assertSee('data-news-slider', false)->assertSee('1 farm job is open')
            ->assertDontSee('data-news-prev', false);
    }
}
