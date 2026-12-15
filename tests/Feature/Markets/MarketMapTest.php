<?php

namespace Tests\Feature\Markets;

use App\Models\Market;
use App\Models\MarketPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * F12 slice 2: the market map (markets.map). Each market with a location is a pin; the visitor's pin sends them to
 * the nearby list. Leaflet is served from this website; the server never calls an outside service for this page.
 * Without JavaScript the same markets are listed.
 */
class MarketMapTest extends TestCase
{
    use MarketDistanceHelpers, RefreshDatabase;

    /** @return list<array<string, mixed>> the pins the page gives the map script */
    private function pins(string $html): array
    {
        $this->assertSame(1, preg_match('/data-markets="([^"]*)"/', $html, $match));

        return json_decode(html_entity_decode($match[1], ENT_QUOTES), true);
    }

    public function test_every_market_with_a_location_is_a_pin(): void
    {
        Http::fake();
        Market::factory()->withoutLocation()->create(['name' => 'Unmapped Hat']);
        MarketPrice::factory()->for($this->market('Kawran Bazar'))->create(); // potato today: vegetables

        $html = $this->get(route('markets.map'))
            ->assertOk()
            ->assertSee(asset('vendor/leaflet/leaflet.js'))
            ->assertSee(asset('vendor/leaflet/leaflet.css'))
            ->assertSee('js/markets-map.js')
            ->getContent();

        $pins = collect($this->pins($html))->keyBy('name');
        $this->assertCount(49, $pins); // 8 initial markets + Mawa Ghat + 40 across the country
        $this->assertFalse($pins->has('Unmapped Hat'));

        $kawran = $this->market('Kawran Bazar');
        $this->assertSame([
            'name' => 'Kawran Bazar',
            'area' => 'Tejgaon, Dhaka',
            'groups' => 'Vegetables',
            'url' => route('markets.show', $kawran),
            'lat' => 23.75127,
            'lng' => 90.39278,
        ], $pins['Kawran Bazar']);

        Http::assertNothingSent();
    }

    public function test_a_market_name_cannot_break_out_of_the_pin_data(): void
    {
        Market::factory()->create(['name' => '"><script>alert(1)</script>']);

        $html = $this->get(route('markets.map'))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertContains('"><script>alert(1)</script>', array_column($this->pins($html), 'name'));
    }

    public function test_the_group_chips_filter_the_pins(): void
    {
        MarketPrice::factory()->for($this->market('Khatunganj'))->create(['item_code' => 'fish_hilsa']);

        $html = $this->get(route('markets.map', ['group' => 'fish']))
            ->assertOk()
            ->assertSee('<a href="'.e(route('markets.map', ['group' => 'fish'])).'" class="chip"  aria-current="true"', false)
            ->getContent();

        $this->assertSame(['Khatunganj'], array_column($this->pins($html), 'name'));
        // "Find markets near here" keeps the filter.
        $this->assertStringContainsString('data-near-url="'.e(route('markets.index', ['group' => 'fish'])).'"', $html);
    }

    public function test_a_location_in_the_url_becomes_the_visitor_pin(): void
    {
        Http::fake();

        $this->get(route('markets.map', self::GULSHAN))
            ->assertOk()
            ->assertSee('data-you-lat="23.81" data-you-lng="90.41"', false);

        Http::assertNothingSent();
    }

    public function test_without_javascript_the_markets_are_listed_with_the_place_search(): void
    {
        $this->get(route('markets.map'))
            ->assertOk()
            ->assertSee('The map needs JavaScript')
            ->assertSee('class="stack markets-no-js"', false)
            ->assertSee(route('markets.show', $this->market('Shaheb Bazar')));
    }

    public function test_the_list_and_the_map_link_to_each_other(): void
    {
        Http::fake();

        $this->get(route('markets.index'))->assertSee(route('markets.map'));
        $this->get(route('markets.map'))->assertSee(route('markets.index'));
    }

    public function test_leaflet_is_stored_in_the_project_with_its_licence(): void
    {
        foreach (['leaflet.js', 'leaflet.css', 'LICENSE', 'images/marker-icon.png', 'images/marker-icon-2x.png', 'images/marker-shadow.png'] as $file) {
            $this->assertFileExists(public_path('vendor/leaflet/'.$file));
        }
        // The published checksum of Leaflet 1.9.4's leaflet.js (leafletjs.com/download.html).
        $this->assertSame('20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=', base64_encode(hash_file('sha256', public_path('vendor/leaflet/leaflet.js'), true)));
    }
}
