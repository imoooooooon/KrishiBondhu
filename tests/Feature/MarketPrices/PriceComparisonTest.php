<?php

namespace Tests\Feature\MarketPrices;

use App\Models\Market;
use App\Models\MarketPrice;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * F13: market price comparison (market-prices.compare). One product's latest actual price at each market, ranked for
 * selling (highest first) or buying (cheapest first), never mixing retail and wholesale.
 */
class PriceComparisonTest extends TestCase
{
    use MarketPriceHelpers, RefreshDatabase;

    private function market(string $name): Market
    {
        return Market::where('name', $name)->firstOrFail();
    }

    /** An actual price; products with one price a day get the "all_day" session (the database checks it). */
    private function price(string $market, string $item, string $unitPrice, array $extra = []): MarketPrice
    {
        $session = MarketPrice::changesDuringDay($item) ? 'morning' : MarketPrice::DAY_SESSION;

        return MarketPrice::factory()->for($this->market($market))
            ->create($extra + ['item_code' => $item, 'unit_price' => $unitPrice, 'price_type' => 'wholesale', 'price_session' => $session]);
    }

    private function compare(array $query = [])
    {
        return $this->get(route('market-prices.compare', $query));
    }

    /** 1. Public access */
    public function test_anyone_can_open_the_comparison_page(): void
    {
        $this->compare()->assertOk()->assertSee('Compare market prices')->assertSee('Choose a product to compare')
            ->assertDontSee('market-prices.compare'); // no longer the "planned page"

        foreach ([Role::BUYER, Role::FARMER, Role::SELLER, Role::PRICE_CONTRIBUTOR] as $role) {
            $this->actingAs(User::factory()->withRoles($role)->create())->compare(['item' => 'potato'])->assertOk();
        }
    }

    /** 2. Valid comparison and stable sorting */
    public function test_selling_ranks_the_highest_price_first_and_ties_by_market_name(): void
    {
        $this->price('Kawran Bazar', 'potato', '28.00');
        $this->price('Shyambazar', 'potato', '31.50');
        $this->price('Jatrabari', 'potato', '28.00');   // same as Kawran Bazar: Jatrabari comes first by name
        $this->price('Mohasthan Hat', 'potato', '22.00');

        $this->compare(['item' => 'potato', 'mode' => 'sell'])->assertOk()
            ->assertSee('Potato: where to sell (wholesale prices, highest first)')
            ->assertSeeInOrder(['Shyambazar', '31.50', 'Jatrabari', '28.00', 'Kawran Bazar', '28.00', 'Mohasthan Hat', '22.00']);
    }

    public function test_buying_ranks_the_cheapest_price_first_and_sell_is_the_default(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00', ['price_type' => 'retail']);
        $this->price('Jatrabari', 'potato', '26.00', ['price_type' => 'retail']);
        $this->price('Shyambazar', 'potato', '40.00');

        $this->compare(['item' => 'potato', 'mode' => 'buy'])->assertOk()
            ->assertSee('Potato: where to buy (retail prices, cheapest first)')
            ->assertSeeInOrder(['Jatrabari', '26.00', 'Kawran Bazar', '30.00'])
            ->assertDontSee('40.00');

        // No mode: selling, wholesale.
        $this->compare(['item' => 'potato'])->assertSee('Potato: where to sell (wholesale prices, highest first)')->assertSee('40.00');
    }

    /** 3. Retail and wholesale are never mixed; every mode works with every type */
    public function test_retail_and_wholesale_are_ranked_separately_in_every_combination(): void
    {
        $this->price('Kawran Bazar', 'onion', '50.00');                               // wholesale
        $this->price('Jatrabari', 'onion', '45.00');                                  // wholesale
        $this->price('Kawran Bazar', 'onion', '65.00', ['price_type' => 'retail']);
        $this->price('Jatrabari', 'onion', '70.00', ['price_type' => 'retail']);

        $cases = [
            ['sell', 'wholesale', ['Kawran Bazar', '50.00', 'Jatrabari', '45.00'], ['65.00', '70.00']],
            ['buy', 'wholesale', ['Jatrabari', '45.00', 'Kawran Bazar', '50.00'], ['65.00', '70.00']],
            ['sell', 'retail', ['Jatrabari', '70.00', 'Kawran Bazar', '65.00'], ['45.00', '50.00']],   // a farmer selling at retail
            ['buy', 'retail', ['Kawran Bazar', '65.00', 'Jatrabari', '70.00'], ['45.00', '50.00']],
        ];

        foreach ($cases as [$mode, $type, $order, $hidden]) {
            $response = $this->compare(['item' => 'onion', 'mode' => $mode, 'type' => $type])->assertOk()->assertSeeInOrder($order);
            foreach ($hidden as $value) {
                $response->assertDontSee($value);
            }
        }
    }

    /** 4. The latest row: newest date, then the latest session, then the highest id */
    public function test_the_latest_price_follows_date_then_session_then_id(): void
    {
        $other = $this->contributor();

        // Kawran Bazar, fish: yesterday's evening is older than today's morning.
        $this->price('Kawran Bazar', 'fish_rui', '400.00', ['price_date' => $this->daysFromToday(-1), 'price_session' => 'evening']);
        $this->price('Kawran Bazar', 'fish_rui', '350.00', ['price_session' => 'morning']);

        // Jatrabari, fish, today: the evening price wins over the morning one, even though it was recorded first.
        $this->price('Jatrabari', 'fish_rui', '390.00', ['price_session' => 'evening']);
        $this->price('Jatrabari', 'fish_rui', '310.00', ['price_session' => 'morning']);

        // Shyambazar, fish, today evening by two contributors: the higher id wins.
        $this->price('Shyambazar', 'fish_rui', '300.00', ['price_session' => 'evening']);
        MarketPrice::factory()->for($this->market('Shyambazar'))->for($other, 'contributor')
            ->create(['item_code' => 'fish_rui', 'unit_price' => '360.00', 'price_type' => 'wholesale', 'price_session' => 'evening']);

        $response = $this->compare(['item' => 'fish_rui'])->assertOk()
            ->assertSeeInOrder(['Jatrabari', '390.00', 'Shyambazar', '360.00', 'Kawran Bazar', '350.00']);
        foreach (['400.00', '310.00', '300.00'] as $replaced) {
            $response->assertDontSee($replaced);
        }
    }

    /** 5. Estimates and withdrawn entries never count; contributors and notes are never shown */
    public function test_estimates_and_withdrawn_prices_are_excluded_and_contributors_stay_private(): void
    {
        $contributor = User::factory()->withRoles(Role::PRICE_CONTRIBUTOR)->create(['name' => 'Rahim Contributor']);
        $this->price('Kawran Bazar', 'potato', '30.00', ['price_date' => $this->daysFromToday(-1), 'contributor_id' => $contributor->id, 'note' => 'Private note here']);
        $withdrawn = $this->price('Kawran Bazar', 'potato', '99.00');
        $withdrawn->forceFill(['withdrawal_reason' => 'Wrong market.', 'deleted_at' => now()])->save();
        MarketPrice::factory()->for($this->market('Jatrabari'))->estimate()->create(['item_code' => 'potato', 'price_type' => 'wholesale', 'unit_price' => '77.00']);

        $this->compare(['item' => 'potato'])->assertOk()
            ->assertSee('Kawran Bazar')->assertSee('30.00')         // the withdrawn price falls back to yesterday's
            ->assertDontSee('99.00')->assertDontSee('77.00')->assertDontSee('Jatrabari')
            ->assertDontSee('Rahim Contributor')->assertDontSee('Private note here')
            ->assertSee('Only one market has a price, so there is nothing to compare it with yet.');
    }

    /** 6. The unit of each product */
    public function test_prices_show_the_products_unit(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Kawran Bazar', 'milk_cow', '90.00');
        $this->price('Kawran Bazar', 'egg_chicken', '150.00');

        $this->compare(['item' => 'potato'])->assertSee('/kg');
        $this->compare(['item' => 'milk_cow'])->assertSee('/litre')->assertDontSee('/kg');
        $this->compare(['item' => 'egg_chicken'])->assertSee('/dozen')->assertDontSee('/kg');
    }

    public function test_vegetables_and_fish_show_the_session_and_other_products_do_not(): void
    {
        $this->price('Kawran Bazar', 'tomato', '60.00', ['price_session' => 'afternoon']);
        $this->price('Kawran Bazar', 'rice_coarse', '55.00');

        $this->compare(['item' => 'tomato'])->assertSee('Afternoon');
        $this->compare(['item' => 'rice_coarse'])->assertDontSee('Whole day');
    }

    /** 7. Empty, invalid, one-market and old-price states */
    public function test_a_product_without_prices_of_that_type_says_so_and_offers_the_other_type(): void
    {
        $this->price('Kawran Bazar', 'garlic', '180.00', ['price_type' => 'retail']);

        $this->compare(['item' => 'garlic', 'mode' => 'sell'])->assertOk()
            ->assertSee('No wholesale prices for Garlic yet')
            ->assertSee(route('market-prices.compare', ['item' => 'garlic', 'mode' => 'sell', 'type' => 'retail']));
    }

    public function test_invalid_values_go_back_to_the_empty_page_with_the_error(): void
    {
        foreach ([['item' => 'camel'], ['item' => 'potato', 'mode' => 'steal'], ['item' => 'potato', 'type' => 'auction']] as $query) {
            $this->compare($query)->assertRedirect(route('market-prices.compare'));
        }

        $this->followingRedirects()->compare(['item' => 'camel'])->assertOk()
            ->assertSee('This comparison could not be shown')->assertSee('Choose a product from the list.')
            ->assertSee('Choose a product to compare');
    }

    public function test_only_recent_prices_are_ranked_and_older_ones_are_listed_with_their_age(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00', ['price_date' => $this->daysFromToday(-6)]); // 7th day: still recent
        $this->price('Jatrabari', 'potato', '28.00');
        $this->price('Shyambazar', 'potato', '45.00', ['price_date' => $this->daysFromToday(-7)]);  // 8 days: older
        $this->price('Mohasthan Hat', 'potato', '20.00', ['price_date' => $this->daysFromToday(-12)]);

        $this->compare(['item' => 'potato'])->assertOk()
            ->assertSeeInOrder(['Kawran Bazar', '30.00', '6 days ago', 'Jatrabari', '28.00', 'today',
                'Markets with an older price (not ranked)', 'Shyambazar', '45.00', '7 days ago', 'Mohasthan Hat', '20.00', '12 days ago'])
            ->assertDontSee('No market has a price from the last 7 days');
    }

    public function test_with_no_recent_price_every_latest_price_is_ranked_with_its_age(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00', ['price_date' => $this->daysFromToday(-20)]);
        $this->price('Jatrabari', 'potato', '35.00', ['price_date' => $this->daysFromToday(-9)]);

        $this->compare(['item' => 'potato'])->assertOk()
            ->assertSee('No market has a price from the last 7 days')
            ->assertSeeInOrder(['Jatrabari', '35.00', '9 days ago', 'Kawran Bazar', '30.00', '20 days ago'])
            ->assertDontSee('Markets with an older price (not ranked)');
    }

    /** No N+1: the number of queries does not grow with the number of markets. */
    public function test_the_query_count_does_not_grow_with_the_number_of_markets(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00');
        $one = $this->countQueries(fn () => $this->compare(['item' => 'potato'])->assertOk());

        foreach (['Jatrabari', 'Shyambazar', 'Mohasthan Hat', 'Khatunganj', 'Baneshwar Hat', 'Mawa Ghat'] as $name) {
            $this->price($name, 'potato', '31.00');
        }
        $seven = $this->countQueries(fn () => $this->compare(['item' => 'potato'])->assertOk());

        $this->assertSame($one, $seven);
    }

    public function test_the_page_is_in_bangla_for_bangla_visitors(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00', ['price_date' => $this->daysFromToday(-3)]);
        $this->price('Jatrabari', 'potato', '28.00');

        $this->withSession(['locale' => 'bn'])->compare(['item' => 'potato'])->assertOk()
            ->assertSee('বাজারদর তুলনা')->assertSee('কারওয়ান বাজার')->assertSee('৩০.০০')->assertSee('৩ দিন আগে')->assertSee('আজ');
    }

    /** 8. F11's own price page is unchanged; F14 stays planned */
    public function test_the_f11_price_page_still_works_and_trends_stay_planned(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00', ['price_type' => 'retail']);

        $this->get(route('market-prices.index'))->assertOk()->assertSee('Market prices')->assertSee('Potato')->assertSee('30.00');
        $this->get(route('market-prices.trends'))->assertOk()->assertSee('market-prices.trends');
    }

    /** Slice 2: Highest / Lowest marks and the exact gap from the best price */
    public function test_selling_marks_highest_and_lowest_and_shows_each_gap_from_the_best_price(): void
    {
        $this->price('Shyambazar', 'potato', '31.50');
        $this->price('Kawran Bazar', 'potato', '28.00');
        $this->price('Mohasthan Hat', 'potato', '22.00');

        // 31.50 is best; 3.50 / 31.50 = 11.11% and 9.50 / 31.50 = 30.16%, one decimal, half up.
        $this->compare(['item' => 'potato', 'mode' => 'sell'])->assertOk()
            ->assertSee('Compared with the best')
            ->assertSeeInOrder(['Shyambazar', '31.50', 'Highest', 'Best price',
                'Kawran Bazar', '28.00', '৳ 3.50 less (11.1%)',
                'Mohasthan Hat', '22.00', 'Lowest', '৳ 9.50 less (30.2%)']);
    }

    public function test_buying_measures_the_gap_from_the_cheapest_price(): void
    {
        $this->price('Jatrabari', 'potato', '26.00', ['price_type' => 'retail']);
        $this->price('Kawran Bazar', 'potato', '30.00', ['price_type' => 'retail']);
        $this->price('Shyambazar', 'potato', '39.00', ['price_type' => 'retail']);

        $this->compare(['item' => 'potato', 'mode' => 'buy'])->assertOk()
            ->assertSeeInOrder(['Jatrabari', '26.00', 'Lowest', 'Best price',
                'Kawran Bazar', '30.00', '৳ 4.00 more (15.4%)',
                'Shyambazar', '39.00', 'Highest', '৳ 13.00 more (50.0%)']);
    }

    public function test_the_gap_is_exact_decimal_arithmetic_rounded_half_up(): void
    {
        $this->price('Kawran Bazar', 'rice_fine', '40.00');
        $this->price('Jatrabari', 'rice_fine', '39.98'); // 0.02 / 40 = 0.05% exactly: half up gives 0.1

        $this->compare(['item' => 'rice_fine', 'mode' => 'sell'])->assertOk()->assertSee('৳ 0.02 less (0.1%)');
    }

    public function test_equal_prices_are_all_best_and_are_not_marked_highest_or_lowest(): void
    {
        $this->price('Kawran Bazar', 'potato', '28.00');
        $this->price('Jatrabari', 'potato', '28.00');

        $page = $this->compare(['item' => 'potato'])->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'Best price'));
        $page->assertDontSee('Highest')->assertDontSee('Lowest');

        // A tie at the top: both get the mark.
        $this->price('Mohasthan Hat', 'potato', '20.00');
        $page = $this->compare(['item' => 'potato'])->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'Highest'));
        $this->assertSame(1, substr_count($page->getContent(), 'Lowest'));
    }

    public function test_older_unranked_prices_are_not_compared(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '20.00', ['price_date' => $this->daysFromToday(-10)]);

        $this->compare(['item' => 'potato'])->assertOk()
            ->assertSee('Markets with an older price (not ranked)')->assertSee('Best price')
            ->assertDontSee('less (')->assertDontSee('Lowest');
    }

    public function test_each_market_links_to_its_page_and_to_this_products_price_history_there(): void
    {
        $kawran = $this->market('Kawran Bazar');
        $jatrabari = $this->market('Jatrabari');
        $this->price('Kawran Bazar', 'potato', '30.00');
        $this->price('Jatrabari', 'potato', '25.00', ['price_date' => $this->daysFromToday(-10)]); // older list too

        $this->compare(['item' => 'potato'])->assertOk()
            ->assertSee(route('markets.show', $kawran))
            ->assertSee(route('market-prices.index', ['item' => 'potato', 'market' => $kawran->id, 'type' => 'wholesale']))
            ->assertSee(route('markets.show', $jatrabari))
            ->assertSee(route('market-prices.index', ['item' => 'potato', 'market' => $jatrabari->id, 'type' => 'wholesale']))
            ->assertSee('Price history here');
    }

    public function test_the_price_board_links_to_the_comparison(): void
    {
        $this->price('Kawran Bazar', 'potato', '30.00', ['price_type' => 'retail']);
        $this->price('Kawran Bazar', 'onion', '55.00');

        $this->get(route('market-prices.index'))->assertOk()
            ->assertSee('Compare markets')
            ->assertSee('href="'.route('market-prices.compare').'"', false)
            // Retail rows open the buyer's view, wholesale rows the seller's.
            ->assertSee(route('market-prices.compare', ['item' => 'potato', 'mode' => 'buy', 'type' => 'retail']))
            ->assertSee(route('market-prices.compare', ['item' => 'onion', 'mode' => 'sell', 'type' => 'wholesale']))
            ->assertDontSee('Comparing markets and price trends will come later.');

        // With a product chosen, the header button compares that product.
        $this->get(route('market-prices.index', ['item' => 'onion']))->assertOk()
            ->assertSee(route('market-prices.compare', ['item' => 'onion']));
    }

    public function test_the_gap_and_links_are_in_bangla_for_bangla_visitors(): void
    {
        $this->price('Shyambazar', 'potato', '31.50');
        $this->price('Kawran Bazar', 'potato', '28.00');

        $this->withSession(['locale' => 'bn'])->compare(['item' => 'potato'])->assertOk()
            ->assertSee('সেরা দাম')->assertSee('সবচেয়ে বেশি')->assertSee('সবচেয়ে কম')->assertSee('৳ ৩.৫০ কম (১১.১%)')
            ->assertSee('এই বাজারে দামের ইতিহাস');
        $this->withSession(['locale' => 'bn'])->get(route('market-prices.index'))->assertOk()->assertSee('বাজার তুলনা করুন');
    }

    private function countQueries(callable $request): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
