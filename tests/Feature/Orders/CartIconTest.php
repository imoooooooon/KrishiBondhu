<?php

namespace Tests\Feature\Orders;

use App\Models\Cart;
use App\Models\CropListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The number on the header's cart icon, its small window with photos, and the photos in the cart. */
class CartIconTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    private function badge(string $html): ?string
    {
        preg_match('/data-cart-open.*?<\/a>/s', $html, $icon);
        preg_match('/icon-btn__badge"[^>]*>([^<]+)</', $icon[0] ?? '', $m);

        return $m[1] ?? null;
    }

    public function test_the_icon_counts_different_items_on_every_page_and_only_the_own_cart(): void
    {
        $tania = $this->buyer();
        $this->actingAs($tania);
        $this->assertNull($this->badge($this->get(route('home'))->assertOk()->getContent()), 'an empty cart shows no number');
        $this->assertSame(0, Cart::count(), 'looking at a page creates no cart');

        $this->addToCart($tania, $this->crop(), '5');
        $this->addToCart($tania, $this->supply(), '2');
        $this->addToCart($this->buyer(), $this->crop(), '1');

        $this->actingAs($tania);
        foreach (['home', 'marketplace.index', 'dashboard', 'cart.show'] as $route) {
            $html = $this->get(route($route))->assertOk()->assertSee('aria-label="Cart (2)"', false)->getContent();
            $this->assertSame('2', $this->badge($html), $route);
        }
    }

    public function test_the_small_window_lists_the_newest_items_with_their_photos(): void
    {
        $tania = $this->buyer();
        $withPhoto = CropListing::factory()->for($this->farmer(), 'farmer')->withPhotos()->create(['crop_name' => 'Onion', 'quantity' => '50', 'price_per_unit' => '60'])->fresh();
        // The oldest one is left out of the window. Not "Rice": the window shows sellers' names, and a made-up seller can be called Rice.
        foreach (['Cauliflower', 'Wheat', 'Maize', 'Chilli'] as $name) {
            $this->addToCart($tania, $this->crop(null, ['crop_name' => $name]), '1');
        }
        $this->addToCart($tania, $withPhoto, '2');

        $this->actingAs($tania)->get(route('cart.show', ['preview' => 1]))->assertOk()
            ->assertSee('5 items')->assertSeeInOrder([$withPhoto->coverPhoto->url('thumb'), 'Onion', '2 kg', '120.00', 'Chilli', 'Maize', 'Wheat', 'and 1 more item', 'View cart'])
            ->assertDontSee('Cauliflower')->assertDontSee('<html', false);
        $this->get(route('cart.show'))->assertSee($withPhoto->coverPhoto->url('thumb'));

        // A hidden item's photo is private: the cart shows an icon instead of a broken picture.
        $withPhoto->forceFill(['status' => CropListing::STATUS_UNPUBLISHED])->save();
        $this->get(route('cart.show'))->assertOk()->assertSee('Onion')->assertDontSee($withPhoto->coverPhoto->url('thumb'));
    }

    public function test_guests_have_a_plain_link_and_no_window(): void
    {
        $this->get(route('home'))->assertOk()->assertSee(route('cart.show'))->assertDontSee('data-cart-menu', false);
        $this->get(route('cart.show', ['preview' => 1]))->assertRedirect(route('login'));
    }
}
