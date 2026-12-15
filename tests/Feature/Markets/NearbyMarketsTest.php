<?php

namespace Tests\Feature\Markets;

use App\Models\Market;
use App\Models\Role;
use App\Models\User;
use App\Services\MarketDistanceService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * F12 slice 1: the nearby markets page (markets.index). Markets nearest first, with the road distance and the
 * journey time with typical traffic; straight-line distances, labelled, when OSRM is unavailable. The location
 * comes from the URL, is limited to Bangladesh, is rounded before it is sent, and is never stored.
 */
class NearbyMarketsTest extends TestCase
{
    use MarketDistanceHelpers, RefreshDatabase;

    public function test_the_initial_markets_have_locations_in_bangladesh(): void
    {
        $markets = Market::all();

        $this->assertCount(49, $markets); // 8 initial markets + Mawa Ghat + 40 across the country (issue #78)
        foreach ($markets as $market) {
            $this->assertTrue($market->hasLocation(), $market->name.' has no location');
            $this->assertTrue($market->latitude >= 20.5 && $market->latitude <= 26.7, $market->name);
            $this->assertTrue($market->longitude >= 87.9 && $market->longitude <= 92.8, $market->name);
        }
    }

    public function test_a_market_needs_both_coordinates_or_neither(): void
    {
        $this->expectException(QueryException::class);

        Market::factory()->create(['latitude' => 23.81, 'longitude' => null]);
    }

    public function test_without_a_location_every_market_is_listed_and_no_outside_service_is_called(): void
    {
        Http::fake();
        $unlocated = Market::factory()->withoutLocation()->create(['name' => 'Unmapped Hat']);

        $this->get(route('markets.index'))
            ->assertOk()
            ->assertSee('Set your location above to see how far each market is.')
            ->assertSee('Kawran Bazar')->assertSee('Shaheb Bazar')
            ->assertSee('Unmapped Hat')->assertSee('Location not added yet')
            ->assertSee(route('markets.show', $unlocated));

        Http::assertNothingSent();
    }

    public function test_markets_are_ordered_by_road_distance_with_the_journey_time_in_traffic(): void
    {
        $this->atSaturdayNoon(); // normal daytime traffic: × 1.5
        // Kawran Bazar is nearer in a straight line, but Shyambazar is nearer by road.
        $this->fakeServices(['Kawran Bazar' => [9.0, 12], 'Shyambazar' => [5.0, 30]]);

        $this->get(route('markets.index', self::GULSHAN + ['place' => 'Gulshan']))
            ->assertOk()
            ->assertSee('Markets near Gulshan')
            ->assertSee('normal daytime traffic (journey time × 1.5)')
            ->assertSeeInOrder(['Shyambazar', '5.0 km', 'about 45 min', 'Kawran Bazar', '9.0 km', 'about 18 min', 'Jatrabari', '500.0 km'])
            ->assertDontSee('Road distances are not available right now');

        $this->assertCount(1, $this->osrmRequests(), 'one OSRM request covers all the markets');
    }

    public function test_the_shortest_journey_order_sorts_by_journey_time(): void
    {
        $this->atSaturdayNoon();
        $this->fakeServices(['Kawran Bazar' => [9.0, 12], 'Shyambazar' => [5.0, 30]]);

        $this->get(route('markets.index', self::GULSHAN + ['sort' => 'time']))
            ->assertOk()
            ->assertSeeInOrder(['Kawran Bazar', 'about 18 min', 'Shyambazar', 'about 45 min']);
    }

    public function test_the_departure_time_sets_the_traffic_multiplier(): void
    {
        $this->atSaturdayNoon();
        $this->fakeServices(['Kawran Bazar' => [9.0, 30]]);

        // Rush hour: 30 min × 2.
        $this->get(route('markets.index', self::GULSHAN + ['time' => '08:00']))
            ->assertSee('rush hour (journey time × 2)')->assertSee('about 1 h');
        // Night: 30 min × 1.1 = 33 min.
        $this->get(route('markets.index', self::GULSHAN + ['time' => '23:30']))
            ->assertSee('light night traffic (journey time × 1.1)')->assertSee('about 33 min');
        // Tomorrow (Sunday) at noon: ordinary daytime traffic, 30 min × 1.5.
        $this->get(route('markets.index', self::GULSHAN + ['day' => 'tomorrow', 'time' => '12:00']))
            ->assertSee('Leaving tomorrow at 12:00')->assertSee('about 45 min');
    }

    public function test_friday_has_its_own_lighter_traffic(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 20:00', 'Asia/Dhaka')); // Thursday evening
        $this->fakeServices(['Kawran Bazar' => [9.0, 30]]);

        // Tomorrow (Friday) at 09:00: × 1.2, so 36 min.
        $this->get(route('markets.index', self::GULSHAN + ['day' => 'tomorrow', 'time' => '09:00']))
            ->assertSee('Friday traffic (journey time × 1.2)')->assertSee('about 36 min');
    }

    public function test_when_osrm_fails_straight_line_distances_are_shown_and_labelled(): void
    {
        Http::fake(['*/table/v1/driving/*' => Http::response('Service unavailable', 503)]);

        $this->get(route('markets.index', self::GULSHAN))
            ->assertOk()
            ->assertSee('Road distances are not available right now')
            ->assertSee('straight line')
            ->assertDontSee('about ')
            ->assertSeeInOrder(['Kawran Bazar', 'Shyambazar']); // Kawran Bazar is nearest in a straight line
    }

    public function test_when_osrm_cannot_be_reached_the_page_still_works(): void
    {
        Http::fake(['*/table/v1/driving/*' => Http::failedConnection()]);

        $this->get(route('markets.index', self::GULSHAN))
            ->assertOk()
            ->assertSee('Road distances are not available right now');
    }

    public function test_a_market_osrm_finds_no_road_to_shows_its_straight_line_distance(): void
    {
        $kawran = sprintf('%.6F,%.6F', $this->market('Kawran Bazar')->longitude, $this->market('Kawran Bazar')->latitude);
        Http::fake(['*/table/v1/driving/*' => function (Request $request) use ($kawran) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $points = explode(';', urldecode(substr($path, strrpos($path, '/') + 1)));
            $meters = $seconds = [0];
            foreach (array_slice($points, 1) as $point) {
                $meters[] = $point === $kawran ? null : 100000;
                $seconds[] = $point === $kawran ? null : 3600;
            }

            return Http::response(['code' => 'Ok', 'distances' => [$meters], 'durations' => [$seconds]]);
        }]);

        $this->get(route('markets.index', self::GULSHAN))
            ->assertOk()
            ->assertDontSee('Road distances are not available right now')
            ->assertSeeInOrder(['Kawran Bazar', 'straight line', 'Shyambazar', '100.0 km']);
    }

    public function test_road_results_are_cached_so_osrm_is_asked_once(): void
    {
        $this->fakeServices();

        $this->get(route('markets.index', self::GULSHAN))->assertOk();
        $this->get(route('markets.index', self::GULSHAN + ['time' => '08:00', 'sort' => 'time']))->assertOk();

        $this->assertCount(1, $this->osrmRequests());
    }

    public function test_the_location_is_rounded_to_about_100_metres_before_it_is_sent(): void
    {
        $this->fakeServices();

        $this->get(route('markets.index', ['lat' => '23.812345', 'lng' => '90.416789']))->assertOk();

        $url = urldecode($this->osrmRequests()[0][0]->url());
        $this->assertStringContainsString('/table/v1/driving/90.417000,23.812000;', $url);
        $this->assertStringNotContainsString('23.812345', $url);
        $this->assertStringContainsString('sources=0', $url);
    }

    public function test_only_the_nearest_markets_are_sent_for_road_routes(): void
    {
        Market::factory()->count(MarketDistanceService::ROUTED_LIMIT)->create(); // near Bogura
        $this->fakeServices();

        $this->get(route('markets.index', self::GULSHAN))->assertOk();

        $path = parse_url($this->osrmRequests()[0][0]->url(), PHP_URL_PATH);
        $this->assertCount(MarketDistanceService::ROUTED_LIMIT + 1, explode(';', urldecode($path)));
        // The furthest markets are still listed, with their straight-line distance.
        $this->assertSame(Market::count(), substr_count($this->get(route('markets.index', self::GULSHAN))->getContent(), 'class="markets-distance"'));
    }

    public function test_markets_without_a_location_are_listed_apart_and_not_sent(): void
    {
        Market::factory()->withoutLocation()->create(['name' => 'Unmapped Hat']);
        $this->fakeServices();

        $this->get(route('markets.index', self::GULSHAN))
            ->assertOk()
            ->assertSeeInOrder(['Markets near', 'Kawran Bazar', 'Location not added yet', 'Unmapped Hat']);

        $path = parse_url($this->osrmRequests()[0][0]->url(), PHP_URL_PATH);
        $this->assertCount(26, explode(';', urldecode($path)), 'the visitor and the nearest 25 of the 49 markets with a location');
        $this->assertCount(1, $this->osrmRequests()); // the list routes only the nearest 25
    }

    public function test_a_location_outside_bangladesh_is_refused(): void
    {
        Http::fake();

        $this->get(route('markets.index', ['lat' => '51.5072', 'lng' => '-0.1276']))
            ->assertRedirect(route('markets.index'))
            ->assertSessionHasErrors(['lat', 'lng']);
        $this->followingRedirects()->get(route('markets.index', ['lat' => '51.5072', 'lng' => '-0.1276']))
            ->assertOk()->assertSee('This location is outside Bangladesh.');

        Http::assertNothingSent();
    }

    public function test_broken_values_in_the_url_are_refused(): void
    {
        Http::fake();

        $this->get(route('markets.index', ['lat' => '23.81']))->assertSessionHasErrors('lng');
        $this->get(route('markets.index', ['lat' => 'north', 'lng' => '90.41']))->assertSessionHasErrors('lat');
        $this->get(route('markets.index', self::GULSHAN + ['time' => '25:00']))->assertSessionHasErrors('time');
        $this->get(route('markets.index', self::GULSHAN + ['day' => 'yesterday']))->assertSessionHasErrors('day');
        $this->get(route('markets.index', self::GULSHAN + ['sort' => 'price']))->assertSessionHasErrors('sort');

        Http::assertNothingSent();
    }

    public function test_bangla_digits_are_accepted_and_bangla_pages_use_them(): void
    {
        $this->atSaturdayNoon();
        $this->fakeServices(['Kawran Bazar' => [8.9, 30]]);
        $farmer = User::factory()->withRoles(Role::FARMER)->create(['locale' => 'bn']);

        $this->actingAs($farmer)
            ->get(route('markets.index', ['lat' => '২৩.৮১', 'lng' => '৯০.৪১', 'time' => '০৮:০০']))
            ->assertOk()
            ->assertSee('কাছের বাজার')
            ->assertSee('৮.৯ কিমি')
            ->assertSee('প্রায় ১ ঘণ্টা')
            ->assertSee('ব্যস্ত সময় (যাত্রার সময় × ২)');
    }

    public function test_the_visitor_location_is_not_stored(): void
    {
        $this->fakeServices();
        $farmer = User::factory()->withRoles(Role::FARMER)->create();

        $this->actingAs($farmer)->get(route('markets.index', self::GULSHAN + ['place' => 'My village']))->assertOk();

        // F12 puts nothing in the session. (Laravel itself remembers the last page's address, "_previous", for every
        // page; the next page replaces it.) The account is untouched.
        $this->assertSame([], array_diff(array_keys(session()->all()), ['_token', '_previous', '_flash', 'login_web_'.sha1(SessionGuard::class)]));
        $this->assertStringNotContainsString('My village', json_encode(session()->except(['_previous'])));
        $this->assertTrue($farmer->updated_at->equalTo($farmer->fresh()->updated_at));
    }

    public function test_the_market_prices_page_links_to_nearby_markets(): void
    {
        $this->get(route('market-prices.index'))->assertOk()->assertSee(route('markets.index'));
    }
}
