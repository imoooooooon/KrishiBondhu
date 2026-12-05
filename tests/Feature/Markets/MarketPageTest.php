<?php

namespace Tests\Feature\Markets;

use App\Models\Market;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * F12 slice 1: one market's page (markets.show). Where it is, links to its prices and to OpenStreetMap, and,
 * when the visitor's location is in the URL, the road distance and the journey time with typical traffic.
 */
class MarketPageTest extends TestCase
{
    use MarketDistanceHelpers, RefreshDatabase;

    public function test_anyone_can_see_where_a_market_is_without_sharing_a_location(): void
    {
        Http::fake();
        $market = $this->market('Mohasthan Hat');

        $this->get(route('markets.show', $market))
            ->assertOk()
            ->assertSee('Mohasthan Hat')->assertSee('Shibganj')->assertSee('Bogura')
            ->assertSee(e(route('market-prices.index', ['market' => $market->id])), false)
            ->assertSee(e($market->openStreetMapUrl()), false)
            ->assertSee('Set your location to see the road distance and journey time.');

        Http::assertNothingSent();
    }

    public function test_with_a_location_it_shows_road_distance_clear_road_time_and_journey_time(): void
    {
        $this->atSaturdayNoon();
        $this->fakeServices(['Kawran Bazar' => [8.9, 12]]);
        $market = $this->market('Kawran Bazar');

        $this->get(route('markets.show', ['market' => $market] + self::GULSHAN + ['place' => 'Gulshan', 'time' => '09:00']))
            ->assertOk()
            ->assertSee('From Gulshan')
            ->assertSeeInOrder(['Distance by road', '8.9 km', 'Driving time on clear roads', '12 min', 'Journey time in typical traffic', 'about 24 min'])
            ->assertSee('rush hour (journey time × 2)')
            ->assertSee('Directions on OpenStreetMap')
            // The way back to the list keeps the location.
            ->assertSee(e(route('markets.index', self::GULSHAN + ['place' => 'Gulshan', 'day' => 'today', 'time' => '09:00'])), false);

        $this->assertCount(2, explode(';', parse_url($this->osrmRequests()[0][0]->url(), PHP_URL_PATH)), 'only this market is routed');
    }

    public function test_when_osrm_fails_the_straight_line_distance_is_shown(): void
    {
        Http::fake(['*/table/v1/driving/*' => Http::response('Service unavailable', 503)]);

        $this->get(route('markets.show', ['market' => $this->market('Kawran Bazar')] + self::GULSHAN))
            ->assertOk()
            ->assertSee('Straight-line distance')
            ->assertSee('The road distance is not available right now.')
            ->assertDontSee('Directions on OpenStreetMap');
    }

    public function test_a_market_without_a_location_says_so(): void
    {
        Http::fake();
        $market = Market::factory()->withoutLocation()->create(['name' => 'Unmapped Hat']);

        $this->get(route('markets.show', ['market' => $market] + self::GULSHAN))
            ->assertOk()
            ->assertSee('Unmapped Hat')
            ->assertSee('This market’s location has not been added yet, so its distance cannot be shown.', false)
            ->assertDontSee('See on OpenStreetMap');

        Http::assertNothingSent();
    }

    public function test_an_unknown_market_is_not_found(): void
    {
        $this->get('/markets/999999')->assertNotFound();
        $this->get('/markets/kawran')->assertNotFound();
    }
}
