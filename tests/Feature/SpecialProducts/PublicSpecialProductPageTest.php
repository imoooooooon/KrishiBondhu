<?php

namespace Tests\Feature\SpecialProducts;

use App\Models\MarketPrice;
use App\Models\Role;
use App\Models\SpecialProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Issue #71: the public page of a special product and the 3-day breaking window. */
class PublicSpecialProductPageTest extends TestCase
{
    use RefreshDatabase, SpecialProductHelpers;

    public function test_anyone_can_see_the_page_without_the_contributors_name(): void
    {
        $contributor = User::factory()->withRoles(Role::PRICE_CONTRIBUTOR)->create(['name' => 'Rahim Contributor']);
        $special = SpecialProduct::factory()->for($contributor, 'contributor')->for($this->mawaGhat())->create([
            'title' => 'মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!', 'product_name' => 'Hilsa, 30 kg', 'unit_price' => '250000.00', 'unit' => 'piece',
            'story' => 'Caught in the Padma at dawn.',
        ]);

        $this->get(route('special-products.show', $special))->assertOk()
            ->assertSee('মাওয়া ঘাটে আজ ৩০ কেজির ইলিশ!')->assertSee('Hilsa, 30 kg')
            ->assertSee('2,50,000')->assertSee('piece')
            ->assertSee('Mawa Ghat — Louhajang, Munshiganj')
            ->assertSee(route('markets.show', $this->mawaGhat()), false)
            ->assertSee('Caught in the Padma at dawn.')
            ->assertSee('Breaking')
            ->assertDontSee('/photo/', false)
            ->assertDontSee('Rahim Contributor');
    }

    public function test_the_headline_and_story_are_escaped(): void
    {
        $special = SpecialProduct::factory()->create(['title' => '<script>alert(1)</script>', 'story' => '<b>bold</b>']);

        $this->get(route('special-products.show', $special))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<b>bold</b>', false);
    }

    public function test_it_is_breaking_for_three_days_counting_the_day_it_was_seen(): void
    {
        $today = SpecialProduct::factory()->create(['title' => 'Seen today']);
        $twoDaysAgo = SpecialProduct::factory()->seenDaysAgo(2)->create(['title' => 'Seen two days ago']);
        $threeDaysAgo = SpecialProduct::factory()->seenDaysAgo(3)->create(['title' => 'Seen three days ago']);

        $this->assertTrue($today->isBreaking());
        $this->assertTrue($twoDaysAgo->isBreaking());
        $this->assertFalse($threeDaysAgo->isBreaking());
        $this->assertSame(['Seen today', 'Seen two days ago'], SpecialProduct::breaking()->pluck('title')->all());

        // The page stays, without the badge.
        $this->get(route('special-products.show', $threeDaysAgo))->assertOk()->assertDontSee('Breaking');
    }

    public function test_the_usual_retail_price_of_the_same_product_at_that_market_is_shown(): void
    {
        $mawa = $this->mawaGhat();
        $special = SpecialProduct::factory()->for($mawa)->create(['item_code' => 'fish_hilsa']);

        // Not used: an estimate, a wholesale price, another market, another product, older than 30 days.
        MarketPrice::factory()->for($mawa)->estimate()->create(['item_code' => 'fish_hilsa', 'unit_price' => '1111.00']);
        MarketPrice::factory()->for($mawa)->create(['item_code' => 'fish_hilsa', 'price_type' => 'wholesale', 'unit_price' => '2222.00']);
        MarketPrice::factory()->create(['item_code' => 'fish_hilsa', 'unit_price' => '3333.00']);
        MarketPrice::factory()->for($mawa)->create(['item_code' => 'fish_rui', 'unit_price' => '4444.00']);
        MarketPrice::factory()->for($mawa)->create(['item_code' => 'fish_hilsa', 'unit_price' => '5555.00',
            'price_date' => now(MarketPrice::TIMEZONE)->subDays(30)->toDateString()]);

        $this->get(route('special-products.show', $special))->assertOk()->assertDontSee('Usual');

        MarketPrice::factory()->for($mawa)->create(['item_code' => 'fish_hilsa', 'unit_price' => '1650.00']);

        $this->get(route('special-products.show', $special))->assertOk()
            ->assertSee('Usual Hilsa (fish) price here')->assertSee('1,650')
            ->assertDontSee('1,111')->assertDontSee('2,222')->assertDontSee('3,333')->assertDontSee('4,444')->assertDontSee('5,555');
    }

    public function test_the_pages_are_in_bangla_when_bangla_is_chosen(): void
    {
        $contributor = User::factory()->withRoles(Role::PRICE_CONTRIBUTOR)->create(['locale' => 'bn']); // a signed-in user's own language
        $special = SpecialProduct::factory()->for($contributor, 'contributor')->for($this->mawaGhat())
            ->create(['unit_price' => '250000.00', 'unit' => 'piece']);

        $this->withSession(['locale' => 'bn'])->get(route('special-products.show', $special))->assertOk()
            ->assertSee('তাজা খবর')->assertSee('মাওয়া ঘাট')->assertSee('২,৫০,০০০')->assertSee('পিস')
            ->assertSee('এই বাজার আমার থেকে কত দূরে?');

        $this->actingAs($contributor)->get(route('contributor.special-products.create'))->assertOk()
            ->assertSee('বিশেষ পণ্য লিখুন')->assertSee('শিরোনাম')->assertSee('প্রতি কেজি');
        $this->actingAs($contributor)->get(route('contributor.special-products.index'))->assertOk()
            ->assertSee('আমার বিশেষ পণ্য');
        $this->actingAs($contributor)->get(route('contributor.special-products.edit', $special))->assertOk()
            ->assertSee('বিশেষ পণ্য সংশোধন');
    }

    public function test_an_unknown_special_product_is_not_found(): void
    {
        $this->get('/special-products/999999')->assertNotFound();
    }
}
