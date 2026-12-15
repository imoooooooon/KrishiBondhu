<?php

namespace Tests\Feature\MarketPrices;

use App\Models\Market;
use App\Models\MarketPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Markets\MarketDistanceHelpers;
use Tests\TestCase;

/**
 * F13 "after transport": with the visitor's location, each ranked market shows the road distance, the journey time
 * (leaving now, F12's traffic rules) and what the deal is worth after transport, most profitable first.
 * Wholesale: goods one way (tonnes × km × ৳/tonne/km) + the person one way (km × ৳/km). Retail (up to 20 units):
 * the person there and back. OSRM and Nominatim are faked (MarketDistanceHelpers). Saturday noon: × 1.5 traffic.
 */
class PriceComparisonTransportTest extends TestCase
{
    use MarketDistanceHelpers, MarketPriceHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->atSaturdayNoon();
    }

    private function price(string $market, string $item, string $unitPrice, array $extra = []): MarketPrice
    {
        $session = MarketPrice::changesDuringDay($item) ? 'morning' : MarketPrice::DAY_SESSION;

        return MarketPrice::factory()->for($this->market($market))
            ->create($extra + ['item_code' => $item, 'unit_price' => $unitPrice, 'price_type' => 'wholesale', 'price_session' => $session]);
    }

    private function compareFromGulshan(array $query = [])
    {
        return $this->get(route('market-prices.compare', $query + ['lat' => self::GULSHAN['lat'], 'lng' => self::GULSHAN['lng'], 'place' => 'Gulshan, Dhaka']));
    }

    public function test_wholesale_selling_counts_the_goods_one_way_and_your_trip_back_and_puts_the_most_profitable_first(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Jatrabari' => [15.0, 30], 'Mohasthan Hat' => [200.0, 300]]);
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '31.00');
        $this->price('Mohasthan Hat', 'potato', '33.00');

        // Defaults: 100 kg, goods ৳500 per tonne per km, your trip ৳40 per km (one way).
        // Kawran:    3000 − (0.1 t × 10 km × 500 = 500 + 10 × 40 = 400) = 2100.
        // Jatrabari: 3100 − (750 + 600) = 1750.
        // Mohasthan pays the most per kg, but 3300 − (10000 + 8000) is a loss of 14700. Ordered by what you get.
        $page = $this->compareFromGulshan(['item' => 'potato', 'mode' => 'sell'])->assertOk()
            ->assertSee('Potato: where to sell (wholesale, most profitable after transport first)')
            ->assertSee('Distance and journey')->assertSee('After transport (100 kg)')
            ->assertSee('From Gulshan, Dhaka, leaving now (normal daytime traffic).')
            ->assertSee('Transport for 100 kg: the goods one way at ৳ 500 per tonne per km, plus your own trip one way at ৳ 40 per km.')
            ->assertSee('It is taken off what the market pays.')
            ->assertSeeInOrder([
                'Kawran Bazar', '30.00', 'Lowest', '10.0 km', 'about 30 min',
                'You get ৳ 2,100.00', 'Transport ৳ 900.00 (goods ৳ 500.00 + your trip ৳ 400.00)', 'Most profitable',
                'Jatrabari', '31.00', '15.0 km', 'about 45 min', 'You get ৳ 1,750.00',
                'Mohasthan Hat', '33.00', 'Highest', 'Best price', '200.0 km', 'about 7 h 30 min',
                'Loss: ৳ 14,700.00', 'Transport ৳ 18,000.00 (goods ৳ 10,000.00 + your trip ৳ 8,000.00)',
            ]);
        $this->assertSame(1, substr_count($page->getContent(), 'Most profitable'));
        $this->assertCount(1, $this->osrmRequests()); // one routing request for all the markets
    }

    public function test_retail_buying_counts_only_your_trip_there_and_back(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Mohasthan Hat' => [200.0, 300]]);
        $this->price('Kawran Bazar', 'potato', '35.00', ['price_type' => 'retail']);
        $this->price('Mohasthan Hat', 'potato', '25.00', ['price_type' => 'retail']);

        // Default retail quantity: 10 kg. Kawran 350 + 2 × 10 × 40 = 1150. Mohasthan is cheapest, but 250 + 16000.
        $this->compareFromGulshan(['item' => 'potato', 'mode' => 'buy'])->assertOk()
            ->assertSee('Potato: where to buy (retail, most profitable after transport first)')
            ->assertSee('After transport (10 kg)')->assertSee('placeholder="10"', false)
            ->assertSee('Transport: your own trip there and back at ৳ 40 per km.')->assertSee('It is added to what you pay.')
            ->assertSeeInOrder(['Kawran Bazar', '35.00', 'You pay ৳ 1,150.00', 'Transport ৳ 800.00 (your trip there and back)', 'Most profitable',
                'Mohasthan Hat', '25.00', 'Lowest', 'Best price', 'You pay ৳ 16,250.00']);
    }

    public function test_wholesale_buying_adds_the_goods_and_your_trip(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Jatrabari' => [5.0, 15]]);
        $this->price('Kawran Bazar', 'potato', '29.00');
        $this->price('Jatrabari', 'potato', '30.00');

        // Kawran: 2900 + 500 + 400 = 3800. Jatrabari: 3000 + 250 + 200 = 3450: dearer per kg, cheaper in the end.
        $this->compareFromGulshan(['item' => 'potato', 'mode' => 'buy', 'type' => 'wholesale'])->assertOk()
            ->assertSeeInOrder(['Jatrabari', 'You pay ৳ 3,450.00', 'Transport ৳ 450.00 (goods ৳ 250.00 + your trip ৳ 200.00)', 'Most profitable',
                'Kawran Bazar', 'Best price', 'You pay ৳ 3,800.00']);
    }

    public function test_quantity_and_costs_can_be_changed_and_the_maths_is_exact(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Jatrabari' => [12.345, 25]]);
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '31.00');

        // Bangla digits are accepted. 250.5 kg, goods ৳12.50 per tonne per km, your trip ৳35 per km. The km shown is used
        // (12.3, not 12.345). Each part is rounded half up to paisa:
        // Jatrabari: 7765.50 − (250.5 × 12.3 × 12.5 / 1000 = 38.514375 → 38.51 + 12.3 × 35 = 430.50) = 7296.49.
        // Kawran:    7515.00 − (31.3125 → 31.31 + 350.00) = 7133.69.
        $this->compareFromGulshan(['item' => 'potato', 'quantity' => '২৫০.৫', 'rate' => '১২.৫', 'travel' => '৩৫'])->assertOk()
            ->assertSee('After transport (250.5 kg)')
            ->assertSee('value="250.5"', false)->assertSee('value="12.5"', false)->assertSee('value="35"', false)
            ->assertSeeInOrder(['Jatrabari', '12.3 km', 'You get ৳ 7,296.49', 'Transport ৳ 469.01 (goods ৳ 38.51 + your trip ৳ 430.50)', 'Most profitable',
                'Kawran Bazar', 'You get ৳ 7,133.69', 'Transport ৳ 381.31 (goods ৳ 31.31 + your trip ৳ 350.00)']);
    }

    public function test_equal_totals_go_to_the_shorter_journey(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Jatrabari' => [10.0, 40]]);
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '30.00');

        // Both: 2100. By price Jatrabari came first (same price, by name); after transport the shorter journey wins.
        $page = $this->compareFromGulshan(['item' => 'potato'])->assertOk()
            ->assertSeeInOrder(['Kawran Bazar', 'You get ৳ 2,100.00', 'Most profitable', 'Jatrabari', 'You get ৳ 2,100.00']);
        $this->assertSame(1, substr_count($page->getContent(), 'Most profitable'));
    }

    public function test_one_market_is_not_marked_most_profitable(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20]]);
        $this->price('Kawran Bazar', 'potato', '30.00');

        $this->compareFromGulshan(['item' => 'potato'])->assertOk()->assertSee('You get ৳ 2,100.00')->assertDontSee('Most profitable');
    }

    public function test_retail_is_limited_to_20_units(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Jatrabari' => [15.0, 30]]);
        $this->price('Kawran Bazar', 'potato', '35.00', ['price_type' => 'retail']);
        $this->price('Jatrabari', 'potato', '34.00', ['price_type' => 'retail']);

        $this->compareFromGulshan(['item' => 'potato', 'mode' => 'buy', 'quantity' => '20'])->assertOk()
            ->assertSee('After transport (20 kg)')->assertDontSee('Retail is for up to 20 kg');

        // 20.01 kg: the prices still show, but no retail transport figures; a button compares wholesale, keeping the rest.
        $this->compareFromGulshan(['item' => 'potato', 'mode' => 'buy', 'quantity' => '20.01'])->assertOk()
            ->assertSee('35.00')->assertSee('Retail is for up to 20 kg')
            ->assertDontSee('After transport (')->assertDontSee('Most profitable')
            ->assertSee(route('market-prices.compare', ['item' => 'potato', 'mode' => 'buy', 'type' => 'wholesale', 'quantity' => '20.01',
                'rate' => '500', 'travel' => '40', 'lat' => self::GULSHAN['lat'], 'lng' => self::GULSHAN['lng'], 'place' => 'Gulshan, Dhaka']).'#results');
        $this->assertCount(1, $this->osrmRequests()); // only the 20 kg page was routed

        // Wholesale has no such limit.
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->compareFromGulshan(['item' => 'potato', 'mode' => 'buy', 'type' => 'wholesale', 'quantity' => '500'])->assertOk()
            ->assertSee('After transport (500 kg)');
    }

    public function test_compare_and_the_other_buttons_land_on_the_results(): void
    {
        $this->fakeServices();

        $this->get(route('market-prices.compare', ['item' => 'potato']))->assertOk()
            ->assertSee('action="'.route('market-prices.compare').'#results"', false)
            ->assertSee('id="results"', false)
            // No retail prices: the button to compare wholesale also lands on the results.
            ->assertSee(route('market-prices.compare', ['item' => 'potato', 'mode' => 'sell', 'type' => 'retail', 'rate' => '500', 'travel' => '40']).'#results');
    }

    public function test_without_road_distances_straight_lines_are_used_and_said_so(): void
    {
        Http::fake(['*/table/v1/driving/*' => Http::response('down', 503), '*/reverse*' => Http::response(['display_name' => 'Gulshan'])]);
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '31.00');

        $this->compareFromGulshan(['item' => 'potato'])->assertOk()
            ->assertSee('Road distances are not available right now')->assertSee('straight line')
            ->assertSee('You get ৳')->assertDontSee('about ');
    }

    public function test_a_market_without_a_location_gets_no_figures_and_comes_last(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Jatrabari' => [15.0, 30]]);
        $this->market('Jatrabari')->forceFill(['latitude' => null, 'longitude' => null])->save();
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '31.00');
        $this->price('Shyambazar', 'potato', '29.00'); // faked as 500 km: 2900 − (25000 + 20000)

        $this->compareFromGulshan(['item' => 'potato'])->assertOk()
            ->assertSeeInOrder(['Kawran Bazar', 'You get ৳ 2,100.00', 'Most profitable', 'Shyambazar', 'Loss: ৳ 42,100.00',
                'Jatrabari', 'Location of this market not known']);
    }

    public function test_older_unranked_markets_are_not_routed(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Jatrabari' => [15.0, 30]]);
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '31.00');
        $this->price('Mohasthan Hat', 'potato', '40.00', ['price_date' => $this->daysFromToday(-10)]);

        $this->compareFromGulshan(['item' => 'potato'])->assertOk();

        $points = explode(';', urldecode(basename(parse_url($this->osrmRequests()[0][0]->url(), PHP_URL_PATH))));
        $this->assertCount(3, $points); // the visitor and the 2 ranked markets
    }

    public function test_without_a_location_the_prices_show_and_the_browser_is_asked_only_when_a_product_is_chosen(): void
    {
        $this->fakeServices();
        $this->price('Kawran Bazar', 'potato', '30.00');

        $this->get(route('market-prices.compare', ['item' => 'potato']))->assertOk()
            ->assertSee('30.00')->assertSee('Add your location above')->assertDontSee('After transport (')
            ->assertSee('data-auto-locate', false);
        $this->get(route('market-prices.compare'))->assertOk()->assertDontSee('data-auto-locate', false);
        $this->assertSame([], $this->osrmRequests());
    }

    public function test_a_typed_place_is_searched_and_several_matches_are_offered(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20]], places: [
            $this->nominatimPlace('Shibganj, Bogura, Rajshahi Division', 24.98, 89.32),
            $this->nominatimPlace('Shibganj, Chapainawabganj, Rajshahi Division', 24.68, 88.17),
        ]);
        $this->price('Kawran Bazar', 'potato', '30.00');

        $this->get(route('market-prices.compare', ['item' => 'potato', 'q' => 'Shibganj', 'quantity' => '50']))->assertOk()
            ->assertSee('Which place do you mean?')->assertSee('Shibganj, Bogura')
            ->assertSee(route('market-prices.compare', ['item' => 'potato', 'mode' => 'sell', 'quantity' => '50', 'rate' => '500', 'travel' => '40',
                'lat' => 24.98, 'lng' => 89.32, 'place' => 'Shibganj, Bogura, Rajshahi Division']).'#results')
            ->assertDontSee('data-auto-locate', false);
    }

    public function test_a_single_match_is_used_straight_away(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20]], places: [$this->nominatimPlace('Savar, Dhaka', 23.85, 90.26)]);
        $this->price('Kawran Bazar', 'potato', '30.00');

        $this->get(route('market-prices.compare', ['item' => 'potato', 'q' => 'Savar']))->assertOk()
            ->assertSee('From Savar, Dhaka, leaving now')->assertSee('You get ৳ 2,100.00');
    }

    public function test_the_location_is_rounded_before_it_is_sent(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20]]);
        $this->price('Kawran Bazar', 'potato', '30.00');

        $this->get(route('market-prices.compare', ['item' => 'potato', 'lat' => '23.812345', 'lng' => '90.414999', 'place' => 'Home']))->assertOk();

        $this->assertStringContainsString('90.415000,23.812000', urldecode($this->osrmRequests()[0][0]->url()));
    }

    public function test_invalid_quantity_rate_or_location_go_back_with_the_error(): void
    {
        $this->fakeServices();

        foreach ([['quantity' => '0'], ['quantity' => 'lots'], ['rate' => '-5'], ['travel' => '-1'], ['travel' => 'free'], ['quantity' => '1.234'], ['lat' => '40', 'lng' => '90.4']] as $bad) {
            $this->get(route('market-prices.compare', ['item' => 'potato'] + $bad))->assertRedirect(route('market-prices.compare'));
        }

        $this->followingRedirects()->get(route('market-prices.compare', ['item' => 'potato', 'lat' => '40', 'lng' => '90.4']))
            ->assertSee('This location is outside Bangladesh.');
    }

    public function test_more_than_25_ranked_markets_are_all_routed_by_road_25_per_request(): void
    {
        $this->fakeServices(); // every market 500 km, 600 min by road
        $markets = Market::whereNotNull('latitude')->orderBy('id')->take(30)->get();
        foreach ($markets as $i => $market) {
            $this->price($market->name, 'potato', (string) (20 + $i).'.00');
        }

        $page = $this->compareFromGulshan(['item' => 'potato'])->assertOk()
            ->assertDontSee('straight line')->assertDontSee('Location of this market not known')->getContent();

        // 30 markets: one request for 25 of them, one for the other 5. Every row has road figures.
        $points = array_map(fn ($request) => count(explode(';', urldecode(parse_url($request[0]->url(), PHP_URL_PATH)))), $this->osrmRequests());
        $this->assertSame([26, 6], $points);
        $this->assertSame(30, substr_count($page, 'Loss: ')); // 500 km each way costs more than 100 kg of potatoes
    }

    public function test_each_visitor_gets_30_comparisons_a_minute_counted_apart_from_the_market_pages(): void
    {
        $this->fakeServices();

        for ($i = 0; $i < 30; $i++) {
            $this->get(route('market-prices.compare'))->assertOk();
        }

        $this->get(route('market-prices.compare'))->assertTooManyRequests();
        $this->get(route('markets.map'))->assertOk(); // F12's pages have their own allowance
    }

    public function test_the_transport_columns_are_in_bangla_for_bangla_visitors(): void
    {
        $this->fakeServices(['Kawran Bazar' => [10.0, 20], 'Jatrabari' => [15.0, 30]]);
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '31.00');

        $this->withSession(['locale' => 'bn'])->compareFromGulshan(['item' => 'potato'])->assertOk()
            ->assertSee('দূরত্ব ও যাত্রার সময়')->assertSee('আপনি পাবেন ৳ ২,১০০.০০')->assertSee('সবচেয়ে লাভজনক')
            ->assertSee('পরিবহন ৳ ৯০০.০০ (মাল ৳ ৫০০.০০ + আপনার যাতায়াত ৳ ৪০০.০০)');
    }
}
