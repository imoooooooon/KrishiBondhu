<?php

namespace Tests\Feature\MarketPrices;

use App\Models\Market;
use App\Models\MarketPrice;
use App\Models\Role;
use App\Models\User;
use App\Services\MarketPriceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * F14: market price trends (market-prices.trends). One product at one market, one price type and one period: the saved
 * price of each day and a summary. Estimates and withdrawn prices never count and missing days are never filled in.
 */
class PriceTrendsTest extends TestCase
{
    use MarketPriceHelpers, RefreshDatabase;

    /** A wholesale potato price at Kawran Bazar, $daysAgo days before today, unless $extra says otherwise. */
    private function price(int $daysAgo, string $unitPrice, array $extra = []): MarketPrice
    {
        return MarketPrice::factory()->create($extra + [
            'market_id' => $this->kawranBazar()->id,
            'price_type' => 'wholesale',
            'unit_price' => $unitPrice,
            'price_date' => $this->daysFromToday(-$daysAgo),
        ]);
    }

    private function trends(array $query = [])
    {
        return $this->get(route('market-prices.trends', $query + ['item' => 'potato', 'market' => $this->kawranBazar()->id]));
    }

    private function trend(int $days = 30, string $type = 'wholesale', string $item = 'potato'): array
    {
        return app(MarketPriceService::class)->trend($item, $this->kawranBazar()->id, $type, $days);
    }

    /** @return list<string> the day prices, oldest first */
    private function dayPrices(array $trend): array
    {
        return $trend['days']->map(fn (array $day) => $day['price']->unit_price)->all();
    }

    public function test_anyone_can_open_the_page_and_it_asks_for_a_product_and_a_market(): void
    {
        $this->get(route('market-prices.trends'))->assertOk()->assertSee('Price trends')
            ->assertSee('Choose a product and a market')
            ->assertDontSee('market-prices.trends'); // no longer the "planned page"

        // A product without a market is not enough for a trend.
        $this->get(route('market-prices.trends', ['item' => 'potato']))->assertOk()->assertSee('Choose a product and a market');

        foreach ([Role::BUYER, Role::FARMER, Role::PRICE_CONTRIBUTOR] as $role) {
            $this->actingAs(User::factory()->withRoles($role)->create())->trends()->assertOk();
        }
    }

    public function test_it_lists_the_saved_days_newest_first_with_the_summary(): void
    {
        $this->price(20, '20.00');
        $this->price(10, '31.00');
        $this->price(0, '25.00');

        $this->trends()->assertOk()
            ->assertSee('Potato at Kawran Bazar')
            ->assertSee('Days with a saved price: 3 of 30')
            ->assertSeeInOrder(['Latest price', '25.00', 'Change in this period', '৳ +5.00', '+25.0%', 'Lowest price', '20.00',
                'Highest price', '31.00', 'Average price', '25.33', 'Lowest and highest that day', '25.00', '31.00', '20.00'])
            ->assertSee('/kg');
    }

    public function test_the_summary_is_exact_and_dates_the_lowest_and_highest_price(): void
    {
        $this->price(9, '30.10');
        $this->price(6, '22.05');
        $this->price(3, '22.05'); // as low as 6 days ago: the most recent day is named
        $this->price(1, '27.00');

        $summary = $this->trend()['summary'];

        $this->assertSame('27.00', $summary['latest']->unit_price);
        $this->assertSame('-3.10', $summary['change']);
        $this->assertSame('-10.3', $summary['percent']); // 3.10 / 30.10 = 10.299 %
        $this->assertSame('down', $summary['direction']);
        $this->assertSame($this->daysFromToday(-3), $summary['lowest']->price_date->toDateString());
        $this->assertSame($this->daysFromToday(-9), $summary['highest']->price_date->toDateString());
        $this->assertSame('25.30', $summary['average']); // 101.20 / 4
    }

    public function test_the_average_is_rounded_half_up_to_paisa(): void
    {
        $this->price(2, '10.00');
        $this->price(1, '10.01');

        $this->assertSame('10.01', $this->trend()['summary']['average']); // 10.005
    }

    public function test_a_day_uses_its_latest_session_then_the_latest_entry_and_shows_the_days_range(): void
    {
        $this->price(1, '40.00', ['price_session' => 'evening']);
        $this->price(1, '38.00', ['price_session' => 'evening']); // another contributor, recorded later
        $this->price(1, '45.00', ['price_session' => 'morning']); // recorded last, but an earlier session
        $this->price(0, '36.00');

        $trend = $this->trend();

        $this->assertSame(['38.00', '36.00'], $this->dayPrices($trend));
        $this->assertSame(['38.00', '45.00', 3], [$trend['days'][0]['low'], $trend['days'][0]['high'], $trend['days'][0]['entries']]);
        $this->assertSame('37.00', $trend['summary']['average'], 'each day counts once');

        $this->trends()->assertSeeInOrder(['36.00', 'Morning', '38.00', 'Evening', '38.00', '45.00']);
    }

    public function test_estimates_withdrawn_prices_and_the_other_price_type_never_count(): void
    {
        $this->price(2, '25.00');
        app(MarketPriceService::class)->withdraw($this->price(1, '99.00'), 1, 'Typed the wrong price');
        $this->price(1, '88.00', ['price_type' => 'retail']);
        MarketPrice::factory()->estimate()->create(['market_id' => $this->kawranBazar()->id, 'price_type' => 'wholesale', 'unit_price' => '77.00']);
        // An estimate made yesterday for today is still an estimate today.
        $this->price(0, '66.00', ['price_session' => MarketPrice::DAY_SESSION, 'is_estimate' => true]);

        $this->assertSame(['25.00'], $this->dayPrices($this->trend()));
        $this->assertSame(['88.00'], $this->dayPrices($this->trend(type: 'retail')));
        $this->trends()->assertOk()->assertDontSee('99.00')->assertDontSee('88.00')->assertDontSee('77.00')->assertDontSee('66.00');
    }

    public function test_other_markets_and_other_products_are_left_out(): void
    {
        $this->price(1, '25.00');
        $this->price(1, '71.00', ['market_id' => Market::where('name', 'Jatrabari')->firstOrFail()->id]);
        $this->price(1, '72.00', ['item_code' => 'onion']);

        $this->assertSame(['25.00'], $this->dayPrices($this->trend()));
    }

    public function test_each_period_counts_today_and_stops_at_its_first_day(): void
    {
        foreach ([0, 6, 7, 29, 30, 89, 90, 364, 365] as $daysAgo) {
            $this->price($daysAgo, '30.00');
        }

        foreach ([7 => 2, 30 => 4, 90 => 6, 365 => 8] as $days => $expected) {
            $this->assertCount($expected, $this->trend($days)['days'], "last $days days");
        }

        $this->trends()->assertSee('Days with a saved price: 4 of 30'); // 30 days is the default
        $this->trends(['days' => 7])->assertSee('Days with a saved price: 2 of 7');
        $this->trends(['days' => 365])->assertSee('Days with a saved price: 8 of 365');
    }

    public function test_the_period_follows_the_bangladesh_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-18 20:00:00', 'UTC')); // already 2 am on 19 December in Dhaka
        $this->price(0, '30.00');

        $trend = $this->trend(7);

        $this->assertSame('2026-12-19', $trend['summary']['latest']->price_date->toDateString());
    }

    public function test_days_without_a_price_are_not_filled_in(): void
    {
        $this->price(12, '20.00');
        $this->price(0, '30.00');

        $trend = $this->trend();

        $this->assertSame([$this->daysFromToday(-12), $this->daysFromToday(0)],
            $trend['days']->map(fn (array $day) => $day['price']->price_date->toDateString())->all());
        $this->assertSame('25.00', $trend['summary']['average']);
    }

    public function test_one_day_with_a_price_shows_no_change(): void
    {
        $this->price(3, '30.00');

        $this->assertNull($this->trend()['summary']['change']);
        $this->trends()->assertOk()->assertSee('Only one day in this period has a price')->assertDontSee('Change in this period');
    }

    public function test_an_unchanged_price_is_shown_as_no_change(): void
    {
        $this->price(3, '30.00');
        $this->price(0, '30.00');

        $summary = $this->trend()['summary'];

        $this->assertSame(['0.00', '0.0', 'same'], [$summary['change'], $summary['percent'], $summary['direction']]);
    }

    public function test_an_empty_period_names_the_latest_older_price_and_offers_a_longer_period(): void
    {
        $older = $this->price(45, '30.00');

        $this->trends()->assertOk()
            ->assertSee('No wholesale prices for Potato at Kawran Bazar in this period')
            ->assertSee('The latest saved price is from '.$older->priceDateForDisplay())
            ->assertSee('Show the last 1 year')
            ->assertSee('days=365', false);
    }

    public function test_a_product_nobody_recorded_offers_the_other_type_and_the_comparison(): void
    {
        $this->trends()->assertOk()
            ->assertSee('Nobody has recorded one yet')
            ->assertSee('Show retail prices')
            ->assertSee('type=retail', false)
            ->assertSee(route('market-prices.compare', ['item' => 'potato', 'type' => 'wholesale']))
            ->assertDontSee('Show the last 1 year');
    }

    public function test_products_sold_by_the_litre_or_dozen_keep_their_unit_and_have_no_time_of_day(): void
    {
        $this->price(1, '150.00', ['item_code' => 'egg_chicken', 'price_session' => MarketPrice::DAY_SESSION]);
        $this->price(1, '90.00', ['item_code' => 'milk_cow', 'price_session' => MarketPrice::DAY_SESSION]);

        $this->trends(['item' => 'egg_chicken'])->assertOk()->assertSee('/dozen')->assertDontSee('Time of day');
        $this->trends(['item' => 'milk_cow'])->assertOk()->assertSee('/litre')->assertDontSee('Time of day');
    }

    public function test_wrong_values_in_the_address_are_refused_with_a_message(): void
    {
        $wrong = [
            'item' => ['gold', 'Choose a product from the list.'],
            'market' => ['999999', 'Choose a market from the list.'],
            'type' => ['both', 'Choose wholesale or retail.'],
            'days' => ['14', 'Choose a period from the list.'],
        ];

        foreach ($wrong as $field => [$value, $message]) {
            $this->trends([$field => $value])->assertRedirect(route('market-prices.trends'))->assertSessionHasErrors([$field => $message]);
            $this->followingRedirects()->trends([$field => $value])->assertOk()->assertSee($message);
            $this->followRedirects = false;
        }

        $this->get(route('market-prices.trends').'?item[]=potato')->assertRedirect(route('market-prices.trends'))->assertSessionHasErrors('item');
    }

    public function test_contributors_and_their_notes_are_never_shown(): void
    {
        $contributor = User::factory()->withRoles(Role::PRICE_CONTRIBUTOR)->create(['name' => 'Habib Secret']);
        $this->price(1, '30.00', ['contributor_id' => $contributor->id, 'note' => 'Call me on this number']);

        $this->trends()->assertOk()->assertSee('30.00')->assertDontSee('Habib Secret')->assertDontSee('Call me on this number');
    }

    public function test_the_page_is_in_bangla_with_bangla_digits(): void
    {
        $this->price(5, '28.00');
        $this->price(0, '30.50');

        $this->withSession(['locale' => 'bn'])->trends()->assertOk()
            ->assertSee('দামের ধারা')->assertSee('আলু, কারওয়ান বাজার')->assertSee('গত ৩০ দিন')
            ->assertSee('৩০ দিনের মধ্যে ২ দিনের দাম আছে')->assertSee('৩০.৫০')->assertSee('+২.৫০');
    }

    public function test_more_days_do_not_mean_more_queries(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->trends(['days' => 365])->assertOk();

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };

        $this->price(0, '30.00');
        $count(); // warm-up
        $one = $count();

        foreach (range(1, 25) as $daysAgo) {
            $this->price($daysAgo, '30.00');
        }

        $this->assertSame($one, $count());
    }
}
