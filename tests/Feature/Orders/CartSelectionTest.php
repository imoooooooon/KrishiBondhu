<?php

namespace Tests\Feature\Orders;

use App\Models\CartItem;
use App\Models\CropListing;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The cart under each seller's name, and ordering only the ticked items of one seller. */
class CartSelectionTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    private User $tania;

    private User $karim;

    private CropListing $potato;

    private CropListing $onion;

    private CropListing $chilli;

    /** Karim's potato and onion and Salma's chilli, all in Tania's cart. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->tania = $this->buyer();
        $this->karim = User::factory()->withRoles(Role::FARMER)->create(['name' => 'Karim Mia']);
        $salma = User::factory()->withRoles(Role::FARMER)->create(['name' => 'Salma Khatun']);
        $this->potato = $this->crop($this->karim, ['crop_name' => 'Potato', 'public_area' => 'Shibganj, Bogura']);
        $this->onion = $this->crop($this->karim, ['crop_name' => 'Onion', 'public_area' => 'Sujanagar, Pabna']);
        $this->chilli = $this->crop($salma, ['crop_name' => 'Chilli']);
        foreach ([$this->potato, $this->onion, $this->chilli] as $crop) {
            $this->addToCart($this->tania, $crop, '2')->assertSessionHasNoErrors();
        }
    }

    /** @param  list<int|string>  $items */
    private function tick(array $items, ?User $seller = null): array
    {
        return $this->review($this->tania, ['seller' => ($seller ?? $this->karim)->id, 'catalog' => 'crop', 'items' => ['0', ...$items]]);
    }

    private function lineId(CropListing $crop): int
    {
        return $this->line($this->tania, $crop)->id;
    }

    public function test_each_seller_is_a_group_with_their_name_and_a_tick_box_per_item(): void
    {
        $html = $this->actingAs($this->tania)->get(route('cart.show'))->assertOk()
            ->assertSeeInOrder(['Karim Mia', 'Select all (2)', 'Potato', 'Shibganj, Bogura', 'Onion', 'Sujanagar, Pabna', 'Salma Khatun', 'Chilli'])->getContent();

        $this->assertSame(1, substr_count($html, 'Select all'), 'one item needs no "Select all"');
        foreach ([$this->potato, $this->onion, $this->chilli] as $crop) {
            $this->assertStringContainsString('value="'.$this->lineId($crop).'" form="review-crop-'.$crop->farmer_id.'"', $html);
        }
    }

    public function test_only_the_ticked_items_are_ordered_and_the_rest_stays_in_the_cart(): void
    {
        [$page, $token] = $this->tick([$this->lineId($this->onion)]);
        $page->assertSee('Crops from Karim Mia')->assertSee('Onion')->assertDontSee('Potato')->assertSee('80.00');

        $this->confirm($this->tania, $token)->assertSessionHasNoErrors();

        $this->assertSame(['Onion'], Order::firstOrFail()->items->pluck('item_name')->all());
        $this->assertSame(['12.500', '10.500'], [$this->stock($this->potato), $this->stock($this->onion)]);
        $this->assertEqualsCanonicalizing([$this->potato->id, $this->chilli->id], CartItem::pluck('crop_listing_id')->all());
    }

    public function test_all_ticked_items_of_one_seller_become_one_order(): void
    {
        [, $token] = $this->tick([$this->lineId($this->potato), $this->lineId($this->onion)]);
        $this->confirm($this->tania, $token)->assertSessionHasNoErrors();

        $this->assertSame([1, 2], [Order::count(), Order::first()->items()->count()]);
        $this->assertSame([$this->chilli->id], CartItem::pluck('crop_listing_id')->all());
    }

    public function test_choosing_the_delivery_keeps_the_ticked_items(): void
    {
        $this->onion->deliveryOptions()->delete();
        $this->onion->deliveryOptions()->createMany([['method' => 'pickup'], ['method' => 'farmer_arranged']]);

        $this->tick([$id = $this->lineId($this->onion)])[0]->assertSee('<input type="hidden" name="items[]" value="'.$id.'">', false);
    }

    public function test_nothing_ticked_goes_back_to_the_cart_with_a_message(): void
    {
        foreach ([[], ['abc'], [999999]] as $items) {
            $this->tick($items)[0]->assertRedirect(route('cart.show'))->assertSessionHasErrors(['items' => 'Tick at least one item in your cart to order it.']);
        }
    }

    public function test_items_of_another_seller_or_another_cart_are_never_included(): void
    {
        $this->tick([$this->lineId($this->potato), $this->lineId($this->chilli)])[0]->assertSee('Potato')->assertDontSee('Chilli');

        $other = $this->buyer();
        $this->addToCart($other, $this->potato, '1');
        $this->tick([$this->line($other, $this->potato)->id])[0]->assertRedirect(route('cart.show'));
    }

    public function test_a_sold_out_item_cannot_be_ticked_and_does_not_block_the_others(): void
    {
        $this->potato->forceFill(['quantity' => '0'])->save();

        $html = $this->actingAs($this->tania)->get(route('cart.show'))->assertSee('Sold out.')->assertSee('Review this order')->getContent();
        $this->assertMatchesRegularExpression('/value="'.$this->lineId($this->potato).'" form="[^"]+"\s+disabled/', $html);
        $this->assertNotNull($this->tick([$this->lineId($this->onion)])[1]);
    }

    public function test_a_ticked_item_changed_in_another_tab_needs_a_new_review(): void
    {
        [, $token] = $this->tick([$this->lineId($this->onion)]);
        $line = $this->line($this->tania, $this->onion);
        $this->patch(route('cart.items.update', $line), ['quantity' => '3', 'cart_version' => $line->cart->version]);

        $this->confirm($this->tania, $token)->assertSessionHas('checkout_problems');
        $this->assertSame(0, Order::count());
    }
}
