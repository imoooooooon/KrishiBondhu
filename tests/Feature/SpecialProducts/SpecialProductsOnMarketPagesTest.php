<?php

namespace Tests\Feature\SpecialProducts;

use App\Models\Market;
use App\Models\Role;
use App\Models\SpecialProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Issue #71: special products are shown to everyone on the market pages, and contributors reach theirs from the dashboard. */
class SpecialProductsOnMarketPagesTest extends TestCase
{
    use RefreshDatabase, SpecialProductHelpers;

    public function test_the_market_prices_page_shows_breaking_special_products_to_everyone(): void
    {
        SpecialProduct::factory()->for($this->mawaGhat())->create(['title' => 'Giant hilsa today']);
        SpecialProduct::factory()->seenDaysAgo(3)->create(['title' => 'Old news camel']);
        $withdrawn = SpecialProduct::factory()->create(['title' => 'Withdrawn pumpkin']);
        $withdrawn->forceFill(['withdrawal_reason' => 'Recorded twice.', 'deleted_at' => now()])->save();

        foreach ([null, User::factory()->withRoles(Role::BUYER)->create(), User::factory()->withRoles(Role::FARMER)->create()] as $user) {
            ($user ? $this->actingAs($user) : $this)->get(route('market-prices.index'))->assertOk()
                ->assertSee('Special products right now')->assertSee('Giant hilsa today')->assertSee('Breaking')
                ->assertDontSee('Old news camel')->assertDontSee('Withdrawn pumpkin');
        }
    }

    public function test_choosing_a_market_on_the_prices_page_keeps_only_its_special_products(): void
    {
        SpecialProduct::factory()->for($this->mawaGhat())->create(['title' => 'Giant hilsa today']);
        SpecialProduct::factory()->for(Market::where('name', 'Shyambazar')->firstOrFail())->create(['title' => 'Camel meat at Shyambazar']);

        $this->get(route('market-prices.index', ['market' => $this->mawaGhat()->id]))->assertOk()
            ->assertSee('Giant hilsa today')->assertDontSee('Camel meat at Shyambazar');
    }

    public function test_without_breaking_special_products_the_strip_is_not_shown(): void
    {
        $this->get(route('market-prices.index'))->assertOk()->assertDontSee('Special products right now');
    }

    public function test_a_markets_page_shows_its_special_products_of_the_last_30_days(): void
    {
        $mawa = $this->mawaGhat();
        SpecialProduct::factory()->for($mawa)->create(['title' => 'Giant hilsa today']);
        SpecialProduct::factory()->for($mawa)->seenDaysAgo(29)->create(['title' => 'Hilsa four weeks ago']);
        SpecialProduct::factory()->for($mawa)->seenDaysAgo(30)->create(['title' => 'Hilsa last month']);
        SpecialProduct::factory()->for(Market::where('name', 'Shyambazar')->firstOrFail())->create(['title' => 'Camel meat at Shyambazar']);

        $this->get(route('markets.show', $mawa))->assertOk()
            ->assertSee('Special products at this market')
            ->assertSeeInOrder(['Giant hilsa today', 'Hilsa four weeks ago'])
            ->assertSee(route('special-products.show', SpecialProduct::where('title', 'Giant hilsa today')->sole()), false)
            ->assertDontSee('Hilsa last month')->assertDontSee('Camel meat at Shyambazar');

        $this->get(route('markets.show', Market::where('name', 'Kawran Bazar')->firstOrFail()))->assertOk()
            ->assertDontSee('Special products at this market');
    }

    public function test_the_contributor_dashboard_links_to_my_special_products(): void
    {
        $this->actingAs($this->contributor())->get(route('dashboard'))->assertOk()
            ->assertSee(route('contributor.special-products.index'), false);
        $this->actingAs(User::factory()->withRoles(Role::BUYER)->create())->get(route('dashboard'))->assertOk()
            ->assertDontSee(route('contributor.special-products.index'), false);
    }
}
