<?php

namespace Tests\Feature\Delivery;

use App\Models\CropListing;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Orders\OrderHelpers;
use Tests\TestCase;

/** F4 (issue #108): only the two sides of an order see each other's name and phone, and the seller the address. */
class OrderContactTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    private const ADDRESS = 'Village Char Para, house of Rahim, beside the school';

    private User $karim;

    private User $tania;

    private CropListing $crop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->karim = User::factory()->withRoles(Role::FARMER)->create(['name' => 'Karim Mia', 'phone' => '01711111111']);
        $this->tania = User::factory()->withRoles(Role::BUYER)->create(['name' => 'Tania Rahman', 'phone' => '01722222222']);
    }

    private function order(string $method = 'farmer_arranged'): Order
    {
        $this->crop = $this->crop($this->karim, ['quantity' => '100', 'district' => 'Bogura']);
        $this->crop->deliveryOptions()->delete();
        $this->crop->deliveryOptions()->create(['method' => $method]);
        $this->addToCart($this->tania, $this->crop, '5');
        [, $token] = $this->review($this->tania, ['seller' => $this->karim->id, 'catalog' => 'crop', 'district' => 'Dhaka']);
        $this->confirm($this->tania, $token, self::ADDRESS)->assertSessionHasNoErrors();

        return Order::query()->latest('id')->firstOrFail();
    }

    public function test_both_sides_see_each_other_from_placed_to_completed(): void
    {
        $order = $this->order();

        foreach ([null, Order::STATUS_PROCESSING, Order::STATUS_COMPLETED] as $status) {
            if ($status) {
                $this->advance($this->karim, $order, $status);
            }
            $this->actingAs($this->karim)->get(route('farmer.orders.show', $order))
                ->assertSeeInOrder(['Contact the buyer', 'Tania Rahman', 'tel:01722222222', self::ADDRESS.', Dhaka'], false);
            $this->actingAs($this->tania)->get(route('orders.show', $order))
                ->assertSeeInOrder(['Contact the farmer', 'Karim Mia', 'tel:01711111111', 'Your delivery address', self::ADDRESS], false);
        }
    }

    public function test_cancelling_hides_them_again(): void
    {
        $order = $this->order();
        $this->cancel($this->tania, $order);

        $this->actingAs($this->karim)->get(route('farmer.orders.show', $order))->assertOk()
            ->assertDontSee('Tania Rahman')->assertDontSee('01722222222')->assertDontSee(self::ADDRESS);
        // The buyer still sees the address they typed, but not the farmer's details.
        $this->actingAs($this->tania)->get(route('orders.show', $order))->assertOk()
            ->assertSee(self::ADDRESS)->assertDontSee('Karim Mia')->assertDontSee('01711111111');
    }

    public function test_nothing_is_shown_before_an_order_in_the_lists_or_to_anyone_else(): void
    {
        $order = $this->order();

        // The same pages a buyer sees before ordering, and both order lists.
        $this->addToCart($this->tania, $this->crop, '5');
        $review = route('checkout.show', ['seller' => $this->karim->id, 'catalog' => 'crop', 'district' => 'Dhaka']);
        foreach ([$this->crop->publicUrl(), route('marketplace.index'), route('orders.index')] as $url) {
            $this->actingAs($this->tania)->get($url)->assertOk()->assertDontSee('Karim Mia')->assertDontSee('01711111111');
        }
        // The cart and the review name the seller, never the phone number.
        foreach ([route('cart.show'), $review] as $url) {
            $this->actingAs($this->tania)->get($url)->assertOk()->assertSee('Karim Mia')->assertDontSee('01711111111');
        }
        $this->actingAs($this->karim)->get(route('farmer.orders.index'))->assertOk()
            ->assertDontSee('Tania Rahman')->assertDontSee('01722222222')->assertDontSee(self::ADDRESS);

        $stranger = User::factory()->withRoles(Role::FARMER, Role::BUYER)->create();
        $this->actingAs($stranger)->get(route('orders.show', $order))->assertNotFound();
        $this->actingAs($stranger)->get(route('farmer.orders.show', $order))->assertNotFound();
    }

    public function test_a_pickup_order_tells_the_buyer_where_to_ask(): void
    {
        $order = $this->order('pickup');

        $this->actingAs($this->tania)->get(route('orders.show', $order))
            ->assertSeeInOrder(['01711111111', 'Collect from', 'Bogura', 'Ask by phone for the exact place and time.'])->assertDontSee(self::ADDRESS);
        $this->actingAs($this->karim)->get(route('farmer.orders.show', $order))->assertSee('01722222222')->assertDontSee('Delivery address');
    }

    public function test_orders_without_an_address_say_to_ask_by_phone(): void
    {
        $order = $this->order();
        $order->deliveryArrangement->forceFill(['delivery_address' => null])->save();
        $this->actingAs($this->karim)->get(route('farmer.orders.show', $order))->assertSee('01722222222')->assertSee('This order has no address. Ask the buyer by phone.');

        $order->deliveryArrangement->delete(); // placed before F4
        $this->actingAs($this->karim)->get(route('farmer.orders.show', $order))->assertOk()->assertSee('01722222222')->assertDontSee('Delivery address');
    }

    public function test_people_are_told_before_their_number_is_shared(): void
    {
        $this->order();
        $this->addToCart($this->tania, $this->crop, '5');
        $this->review($this->tania, ['seller' => $this->karim->id, 'catalog' => 'crop', 'district' => 'Dhaka'])[0]->assertSee('you and the farmer see each other’s name and mobile number');
        $notice = 'Only a buyer who places an order sees your mobile number';
        $this->actingAs($this->karim)->get(route('farmer.listings.create'))->assertSee($notice);
        $this->actingAs($this->seller())->get(route('seller.products.create'))->assertSee($notice);
    }
}
