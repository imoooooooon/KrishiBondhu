<?php

namespace Tests\Feature\Delivery;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Orders\OrderHelpers;
use Tests\TestCase;

/** F4 after confirming: both sides see the delivery and the costs the buyer confirmed, on the order and in the lists. */
class OrderCostsTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'delivery.base_kg' => '10', 'delivery.other_district' => ['base' => '150', 'per_kg' => '5'],
            'delivery.packaging_per_kg' => '1', 'delivery.platform_percent' => '1',
        ]);
    }

    /** 50 kg at ৳40 from Bogura to Dhaka, delivered by the farmer: 2000 + 350 + 50 + 20 = 2420. */
    private function order(string $method = 'farmer_arranged', ?string $district = 'Dhaka'): Order
    {
        $crop = $this->crop(null, ['quantity' => '200', 'district' => 'Bogura']);
        $crop->deliveryOptions()->delete();
        $crop->deliveryOptions()->create(['method' => $method]);
        $buyer = $this->buyer();
        $this->addToCart($buyer, $crop, '50');
        [, $token] = $this->review($buyer, array_filter(['seller' => $crop->farmer_id, 'catalog' => 'crop', 'district' => $district]));
        $this->confirm($buyer, $token)->assertSessionHasNoErrors();

        return Order::query()->latest('id')->firstOrFail();
    }

    public function test_the_buyer_and_the_farmer_see_the_same_costs_each_in_their_own_words(): void
    {
        $order = $this->order();
        config(['delivery.other_district.base' => '999', 'delivery.platform_percent' => '50']); // later rates change nothing

        foreach ([[$order->buyer, 'orders.show', 'The farmer delivers it', 'You deliver it'], [$order->seller, 'farmer.orders.show', 'You deliver it', 'The farmer delivers it']] as [$user, $route, $own, $other]) {
            $this->actingAs($user)->get(route($route, $order))->assertOk()
                ->assertSeeInOrder(['Goods subtotal', '2,000.00', $own, 'to Dhaka, another district', '350.00', 'about 50 kg', '50.00', 'Platform charge', '20.00', 'Total', '2,420.00'])
                ->assertDontSee('% of the goods')->assertDontSee($other);
        }
    }

    public function test_a_pickup_order_names_no_district_and_no_delivery_charge(): void
    {
        $order = $this->order('pickup', null);

        $this->actingAs($order->seller)->get(route('farmer.orders.show', $order))
            ->assertSeeInOrder(['The buyer collects it', '0.00', '2,070.00'])->assertDontSee('another district');
    }

    public function test_the_lists_show_the_total(): void
    {
        $order = $this->order();

        $this->actingAs($order->buyer)->get(route('orders.index'))->assertSee('Total ৳2,420')->assertDontSee('Goods subtotal');
        $this->actingAs($order->seller)->get(route('farmer.orders.index'))->assertSee('Total ৳2,420')->assertDontSee('Goods subtotal');
    }

    public function test_an_order_placed_before_f4_still_shows_the_goods_only(): void
    {
        $order = $this->order();
        $order->deliveryArrangement->delete();

        foreach ([[$order->buyer, 'orders'], [$order->seller, 'farmer.orders']] as [$user, $area]) {
            $this->actingAs($user)->get(route("$area.show", $order))->assertOk()->assertSee('2,000.00')
                ->assertSee('Settle the payment and delivery')->assertDontSee('Platform charge')->assertDontSee('2,420.00');
            $this->actingAs($user)->get(route("$area.index"))->assertSee('Goods subtotal ৳2,000');
        }
    }
}
