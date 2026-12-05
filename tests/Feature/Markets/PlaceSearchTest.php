<?php

namespace Tests\Feature\Markets;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * F12 slice 1: a typed place is found with Nominatim, limited to Bangladesh. One result is used straight away;
 * several are offered as choices; none, or a failed search, is explained. Repeated searches are cached.
 */
class PlaceSearchTest extends TestCase
{
    use MarketDistanceHelpers, RefreshDatabase;

    public function test_a_typed_place_with_one_result_is_used_straight_away(): void
    {
        $this->atSaturdayNoon();
        $this->fakeServices(['Mohasthan Hat' => [8.0, 15]], [
            $this->nominatimPlace('Shibganj, Shibganj Upazila, Bogura District, Rajshahi Division, Bangladesh', 24.99, 89.32),
        ]);

        $this->get(route('markets.index', ['q' => 'Shibganj, Bogura']))
            ->assertOk()
            ->assertSee('Markets near Shibganj, Shibganj Upazila, Bogura District') // the first three parts of the address
            ->assertSee('value="Shibganj, Shibganj Upazila, Bogura District"', false) // the place box shows the place found
            ->assertSeeInOrder(['Mohasthan Hat', '8.0 km', 'about 23 min']); // 15 min × 1.5 = 22.5, rounded up

        $search = $this->nominatimRequests()[0][0];
        $this->assertSame('Shibganj, Bogura', $search['q']);
        $this->assertSame('bd', $search['countrycodes']);
        $this->assertStringContainsString('KrishiBondhu', $search->header('User-Agent')[0]);
        $this->assertStringContainsString('/table/v1/driving/89.320000,24.990000;', urldecode($this->osrmRequests()[0][0]->url()));
    }

    public function test_several_results_are_offered_as_choices(): void
    {
        $this->fakeServices([], [
            $this->nominatimPlace('Shibganj, Shibganj Upazila, Bogura District', 24.99, 89.32),
            $this->nominatimPlace('Shibganj, Shibganj Upazila, Chapai Nawabganj District', 24.68, 88.17),
        ]);

        $this->get(route('markets.index', ['q' => 'Shibganj', 'time' => '08:00']))
            ->assertOk()
            ->assertSee('Which place do you mean?')
            ->assertSee('Shibganj, Shibganj Upazila, Chapai Nawabganj District')
            // A choice keeps the departure time and carries the place's coordinates.
            ->assertSee(e(route('markets.index', ['lat' => 24.68, 'lng' => 88.17, 'place' => 'Shibganj, Shibganj Upazila, Chapai Nawabganj District', 'day' => 'today', 'time' => '08:00', 'sort' => 'distance'])), false)
            ->assertDontSee('Markets near');

        $this->assertCount(0, $this->osrmRequests(), 'no distances until a place is chosen');
    }

    public function test_no_result_is_explained(): void
    {
        $this->fakeServices([], []);

        $this->get(route('markets.index', ['q' => 'Atlantis']))
            ->assertOk()
            ->assertSee('No place found')
            ->assertSee('No place in Bangladesh matched “Atlantis”.', false);
    }

    public function test_when_the_search_fails_the_page_still_works(): void
    {
        Http::fake(['*/search*' => Http::response('Too many requests', 429)]);

        $this->get(route('markets.index', ['q' => 'Shibganj']))
            ->assertOk()
            ->assertSee('Place search is not available right now')
            ->assertSee('Kawran Bazar'); // the full market list is still there
    }

    public function test_when_the_search_cannot_be_reached_the_page_still_works(): void
    {
        Http::fake(['*/search*' => Http::failedConnection()]);

        $this->get(route('markets.index', ['q' => 'Shibganj']))
            ->assertOk()
            ->assertSee('Place search is not available right now');
    }

    public function test_a_typed_place_replaces_the_previous_location(): void
    {
        $this->fakeServices([], [$this->nominatimPlace('Puthia, Rajshahi District', 24.36, 88.84)]);

        $this->get(route('markets.index', self::GULSHAN + ['place' => 'Gulshan', 'q' => 'Puthia']))
            ->assertOk()
            ->assertSee('Markets near Puthia, Rajshahi District')
            ->assertDontSee('Markets near Gulshan');
    }

    public function test_use_my_location_names_the_area_and_the_place_box_shows_it(): void
    {
        $this->fakeServices();

        // "Use my location" sends the position only, with an empty place box.
        $this->get(route('markets.index', ['lat' => '23.81234', 'lng' => '90.41', 'q' => '', 'place' => '']))
            ->assertOk()
            ->assertSee('Markets near Gulshan 2, Gulshan, Dhaka')
            ->assertSee('value="Gulshan 2, Gulshan, Dhaka"', false);

        $lookup = $this->reverseRequests()[0][0];
        $this->assertSame('23.812', (string) $lookup['lat'], 'the position is rounded before it is sent');
        $this->assertSame('14', (string) $lookup['zoom']);
        $this->assertCount(0, $this->nominatimRequests(), 'nothing is searched');
    }

    public function test_when_the_area_cannot_be_named_the_box_says_your_current_location(): void
    {
        $this->fakeServices(areaName: null);

        $this->get(route('markets.index', self::GULSHAN))
            ->assertOk()
            ->assertSee('Markets near your current location')
            ->assertSee('value="your current location"', false);
    }

    public function test_a_chosen_place_is_shown_in_the_box_and_not_looked_up_again(): void
    {
        $this->fakeServices();

        $this->get(route('markets.index', self::GULSHAN + ['place' => 'Gulshan, Dhaka']))
            ->assertOk()
            ->assertSee('value="Gulshan, Dhaka"', false);

        $this->assertCount(0, $this->reverseRequests());
    }

    public function test_an_unchanged_place_box_keeps_the_same_location(): void
    {
        $this->fakeServices();

        // Changing only the time sends the box back as it was: no new search, same location.
        $this->get(route('markets.index', self::GULSHAN + ['place' => 'Gulshan, Dhaka', 'q' => ' Gulshan,  Dhaka ', 'time' => '08:00']))
            ->assertOk()
            ->assertSee('Markets near Gulshan, Dhaka')
            ->assertSee('value="Gulshan, Dhaka"', false);

        $this->assertCount(0, $this->nominatimRequests());
        $this->assertStringContainsString('/table/v1/driving/90.410000,23.810000;', urldecode($this->osrmRequests()[0][0]->url()));
    }

    public function test_when_no_single_place_is_found_the_box_keeps_the_typed_text(): void
    {
        $this->fakeServices([], []);

        $this->get(route('markets.index', self::GULSHAN + ['place' => 'Gulshan, Dhaka', 'q' => 'Atlantis']))
            ->assertOk()
            ->assertSee('value="Atlantis"', false)
            ->assertDontSee('Markets near Gulshan');
    }

    public function test_the_place_box_has_no_spell_check(): void
    {
        $this->get(route('markets.index'))->assertOk()->assertSee('name="q" type="search" value=""', false)->assertSee('spellcheck="false"', false);
    }

    public function test_the_same_search_is_sent_to_nominatim_once(): void
    {
        $this->fakeServices([], [$this->nominatimPlace('Puthia, Rajshahi District', 24.36, 88.84)]);

        $this->get(route('markets.index', ['q' => 'Puthia']))->assertOk();
        $this->get(route('markets.index', ['q' => '  puthia ', 'time' => '08:00']))->assertOk();

        $this->assertCount(1, $this->nominatimRequests());
    }

    public function test_results_outside_the_expected_shape_are_ignored(): void
    {
        $this->fakeServices([], [['display_name' => 'Broken result'], $this->nominatimPlace('Puthia, Rajshahi District', 24.36, 88.84)]);

        $this->get(route('markets.index', ['q' => 'Puthia']))
            ->assertOk()
            ->assertSee('Markets near Puthia, Rajshahi District')
            ->assertDontSee('Broken result');
    }

    public function test_a_place_query_that_is_too_long_is_refused(): void
    {
        Http::fake();

        $this->get(route('markets.index', ['q' => str_repeat('a', 121)]))->assertSessionHasErrors('q');

        Http::assertNothingSent();
    }
}
