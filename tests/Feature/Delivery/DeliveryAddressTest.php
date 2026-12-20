<?php

namespace Tests\Feature\Delivery;

use App\Models\DeliveryArrangement;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Orders\OrderHelpers;
use Tests\TestCase;

/** F4 (issue #108): whoever brings the goods gets the buyer's address; nobody else needs one. */
class DeliveryAddressTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    private const ADDRESS = 'Village Char Para, house of Rahim, beside the school';

    /** A buyer's review of 5 kg of potatoes: [buyer, page, token]. */
    private function reviewWith(string $method, ?string $district = 'Dhaka'): array
    {
        $buyer = $this->buyer();
        $crop = $this->crop(null, ['district' => 'Bogura']);
        $crop->deliveryOptions()->delete();
        $crop->deliveryOptions()->create(['method' => $method]);
        $this->addToCart($buyer, $crop, '5');

        return [$buyer, ...$this->review($buyer, array_filter(['seller' => $crop->farmer_id, 'catalog' => 'crop', 'district' => $district]))];
    }

    private function address(): ?string
    {
        return DeliveryArrangement::query()->latest('id')->firstOrFail()->delivery_address;
    }

    public function test_a_delivered_order_asks_for_the_address_and_keeps_it(): void
    {
        foreach (['farmer_arranged', 'third_party'] as $method) {
            [$buyer, $page, $token] = $this->reviewWith($method);
            $page->assertSee('Full address in Dhaka')->assertSee('name="delivery_address"', false);

            $this->confirm($buyer, $token, "  Village Char Para,\n house of Rahim,  beside the school ")->assertSessionHasNoErrors();
            $this->assertSame(self::ADDRESS, $this->address(), $method);
        }
    }

    public function test_without_a_usable_address_nothing_is_ordered_and_the_buyer_can_correct_it(): void
    {
        [$buyer, , $token] = $this->reviewWith('farmer_arranged');

        foreach ([null, '   ', 'Dhaka', str_repeat('ক', 201), ['x']] as $bad) {
            $this->actingAs($buyer)->from(route('checkout.show'))->post(route('checkout.store'), ['review_token' => $token, 'delivery_address' => $bad])
                ->assertRedirect(route('checkout.show').'#confirm')
                ->assertSessionHasErrors(['delivery_address' => 'Write the full address for the delivery, 10 to 200 characters.']);
        }
        $this->assertSame(0, Order::count());

        // The same review still works, and 200 Bangla letters fit.
        $this->confirm($buyer, $token, str_repeat('ক', 200))->assertSessionHasNoErrors();
        $this->assertSame(str_repeat('ক', 200), $this->address());
    }

    public function test_pickup_and_own_transport_ask_for_no_address_and_keep_none(): void
    {
        foreach (['pickup', 'buyer_arranged'] as $method) {
            [$buyer, $page, $token] = $this->reviewWith($method, null);
            $page->assertDontSee('name="delivery_address"', false);

            $this->confirm($buyer, $token, $method === 'pickup' ? null : self::ADDRESS)->assertSessionHasNoErrors();
            $this->assertNull($this->address(), $method);
        }
    }

    public function test_a_double_tap_keeps_one_order_and_its_first_address(): void
    {
        [$buyer, , $token] = $this->reviewWith('farmer_arranged');

        $this->confirm($buyer, $token, self::ADDRESS);
        $this->confirm($buyer, $token, 'Another address, far away')->assertRedirect(route('orders.show', Order::firstOrFail()));

        $this->assertSame([1, self::ADDRESS], [Order::count(), $this->address()]);
    }

    public function test_a_changed_cost_sends_the_buyer_back_with_the_address_still_typed(): void
    {
        [$buyer, , $token] = $this->reviewWith('farmer_arranged');
        config(['delivery.other_district.base' => '999']);

        $this->confirm($buyer, $token, self::ADDRESS)->assertSessionHas('checkout_problems')->assertSessionHasInput('delivery_address', self::ADDRESS);
        $this->assertSame(0, Order::count());
    }
}
