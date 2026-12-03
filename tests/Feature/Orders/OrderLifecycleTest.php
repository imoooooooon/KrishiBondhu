<?php

namespace Tests\Feature\Orders;

use App\Models\CropListing;
use App\Models\Order;
use App\Models\OrderStatusEvent;
use App\Models\Role;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * F5 spec §7, §13, §14, §17 T11, T12, T15, T16, T20: cancelling gives the exact stock back once; the seller's steps
 * never move stock; strangers see nothing; a crash leaves nothing half-done; the lists are scoped and bounded.
 */
class OrderLifecycleTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    public function test_t11_cancelling_restores_each_line_once_even_for_sold_out_and_hidden_items(): void
    {
        $karim = $this->farmer();
        $a = $this->crop($karim, ['crop_name' => 'Potato']);
        $b = $this->crop($karim, ['crop_name' => 'Onion', 'quantity' => '3']);
        $tania = $this->buyer();
        $this->addToCart($tania, $a, '2.5');
        $this->addToCart($tania, $b, '3'); // the last onions
        [, $token] = $this->reviewGroup($tania, $a);
        $this->confirm($tania, $token);
        $order = Order::firstOrFail();
        $this->assertSame(['10.000', '0.000'], [$this->stock($a), $this->stock($b)]);

        // The farmer hides the onion lot; Tania cancels from the confirmation box.
        $b->fresh()->forceFill(['status' => CropListing::STATUS_UNPUBLISHED])->save();
        $this->actingAs($tania)->get(route('orders.show', [$order, 'confirm' => 'cancel']))->assertSee('Cancel Order #'.$order->id.'?');
        $this->assertSame(Order::STATUS_PLACED, $order->fresh()->status, 'opening the box changes nothing');
        $this->cancel($tania, $order, ['confirm' => null])->assertSessionHasErrors('confirm');
        $versions = [$a->fresh()->version, $b->fresh()->version];
        $staleVersion = $order->fresh()->version;
        $this->cancel($tania, $order)->assertRedirect(route('orders.show', $order))->assertSessionHas('status', 'Order cancelled. Its stock went back to the seller.');
        $this->cancel($tania, $order, ['version' => $staleVersion]); // clicked twice

        $this->assertSame(['12.500', '3.000'], [$this->stock($a), $this->stock($b)]);
        $this->assertSame([$versions[0] + 1, $versions[1] + 1], [$a->fresh()->version, $b->fresh()->version]);
        $this->assertSame(['placed', 'cancelled'], $order->events()->pluck('status')->all());
        $this->assertSame(CropListing::STATUS_UNPUBLISHED, $b->fresh()->status, 'cancelling never republishes');
        $this->actingAs($karim)->get(route('farmer.orders.show', $order))->assertSee('The buyer cancelled the order')->assertDontSee('Start processing');
    }

    public function test_t12_processing_closes_cancellation_and_moves_no_stock(): void
    {
        $karim = $this->farmer();
        $crop = $this->crop($karim);
        $tania = $this->buyer();
        $order = $this->buy($tania, $crop, '2.5');
        $tabVersion = $order->version;

        $this->advance($karim, $order, Order::STATUS_COMPLETED)->assertStatus(409); // no skipping
        $this->advance($karim, $order, Order::STATUS_PROCESSING)->assertSessionHas('status', 'Processing started. The buyer can no longer cancel this order.');
        $this->advance($karim, $order, Order::STATUS_PROCESSING, ['version' => $tabVersion])->assertRedirect(); // a repeated click: same result
        $this->cancel($tania, $order, ['version' => $tabVersion])->assertStatus(409)->assertSee('started processing');
        $this->actingAs($tania)->get(route('orders.show', $order))->assertSee('Processing')->assertDontSee('Cancel order');

        $this->advance($karim, $order, Order::STATUS_COMPLETED)->assertSessionHas('status', 'Order completed.');
        $this->advance($karim, $order, Order::STATUS_COMPLETED)->assertRedirect(); // again: nothing new
        $fresh = $order->fresh();
        $this->assertSame([Order::STATUS_COMPLETED, 3, '10.000'], [$fresh->status, $fresh->version, $this->stock($crop)]);
        $this->assertSame(['placed', 'processing', 'completed'], $fresh->events()->pluck('status')->all());
        $this->assertNotNull($fresh->processing_at);
        $this->actingAs($tania)->get(route('orders.show', $order))
            ->assertSeeInOrder(['You placed the order', 'The farmer started processing', 'The farmer completed the order']);
    }

    public function test_t16_strangers_other_sellers_and_the_wrong_area(): void
    {
        $karim = $this->farmer();
        $tania = $this->buyer();
        $cropOrder = $this->buy($tania, $this->crop($karim), '1');
        $mitu = $this->seller();
        $supplyOrder = $this->buy($tania, $this->supply($mitu), '1');

        $salma = User::factory()->withRoles(Role::FARMER, Role::SELLER, Role::BUYER)->create();
        $this->actingAs($salma)->get(route('orders.show', $cropOrder))->assertNotFound();
        $this->actingAs($salma)->get(route('farmer.orders.show', $cropOrder))->assertNotFound();
        $this->cancel($salma, $cropOrder)->assertNotFound();
        $this->advance($salma, $cropOrder, Order::STATUS_PROCESSING)->assertNotFound();
        $this->actingAs($salma)->get(route('orders.index'))->assertDontSee('Order #'.$cropOrder->id);

        // The seller cannot cancel as if they were the buyer; the buyer cannot process.
        $this->cancel($karim, $cropOrder)->assertNotFound();
        $this->advance($tania, $cropOrder, Order::STATUS_PROCESSING)->assertForbidden(); // no Farmer role
        // A crop order is not in the seller area and the reverse; roles are needed for each area.
        $this->actingAs($karim)->get(route('seller.orders.index'))->assertForbidden();
        $this->actingAs($mitu)->get(route('farmer.orders.show', $supplyOrder))->assertForbidden();
        $this->actingAs($mitu)->get(route('seller.orders.show', $supplyOrder))->assertOk()->assertSee('Start processing');
        $this->assertSame([Order::STATUS_PLACED, Order::STATUS_PLACED], [$cropOrder->fresh()->status, $supplyOrder->fresh()->status]);

        $this->app['auth']->forgetGuards();
        $this->get(route('orders.show', $cropOrder))->assertRedirect(route('login'));
    }

    public function test_t15_a_crash_after_the_stock_moved_leaves_nothing_behind(): void
    {
        $karim = $this->farmer();
        $a = $this->crop($karim, ['crop_name' => 'A']);
        $b = $this->crop($karim, ['crop_name' => 'B']);
        $tania = $this->buyer();
        $this->addToCart($tania, $a, '1');
        $this->addToCart($tania, $b, '2');
        $this->reviewGroup($tania, $a);
        $review = collect(session('checkout_reviews'))->last();

        // Crash when the "placed" event is written: after both stock rows were changed.
        OrderStatusEvent::creating(fn () => throw new RuntimeException('simulated crash'));
        try {
            app(CheckoutService::class)->confirm($tania, $review['token'], $review);
            $this->fail('the crash must surface');
        } catch (RuntimeException) {
        }
        OrderStatusEvent::flushEventListeners();

        $this->assertSame([0, '12.500', '12.500'], [Order::count(), $this->stock($a), $this->stock($b)]);
        $this->assertNotNull($this->line($tania, $a), 'the cart lines are still there');

        // And during a cancellation.
        $order = app(CheckoutService::class)->confirm($tania, $review['token'], $review)[0];
        OrderStatusEvent::creating(fn () => throw new RuntimeException('simulated crash'));
        try {
            app(OrderService::class)->cancel($tania, $order, 1);
        } catch (RuntimeException) {
        }
        OrderStatusEvent::flushEventListeners();
        $this->assertSame([Order::STATUS_PLACED, '11.500', '10.500'], [$order->fresh()->status, $this->stock($a), $this->stock($b)]);
    }

    public function test_t20_lists_are_scoped_filtered_stable_and_cost_the_same_for_one_or_twelve_orders(): void
    {
        $karim = $this->farmer();
        $tania = $this->buyer();
        $crop = $this->crop($karim, ['quantity' => '500']);
        $first = $this->buy($tania, $crop, '1');

        DB::enableQueryLog();
        $this->actingAs($tania)->get(route('orders.index'))->assertOk();
        $one = count(DB::getQueryLog());
        DB::disableQueryLog();

        // 13 more orders through the service (the confirm form allows 10 per minute).
        $checkout = app(CheckoutService::class);
        $carts = app(CartService::class);
        for ($i = 0; $i < 13; $i++) {
            $carts->add($tania, $crop->fresh(), '1', (string) Str::uuid());
            $review = $checkout->reviewCartGroup($tania, 'crop-'.$karim->id);
            $checkout->confirm($tania, $review['token'], $review);
        }
        Order::query()->update(['updated_at' => now()]); // ties are ordered by id
        app(OrderService::class)->advance($karim, Order::latest('id')->first(), Order::CATALOG_CROP, Order::STATUS_PROCESSING, 1);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($tania)->get(route('orders.index'))->assertOk()->assertSee('14 orders');
        $twelve = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($one, $twelve, 'twelve cards cost the same queries as one');

        $this->actingAs($tania)->get(route('orders.index', ['page' => 2]))->assertSee('Order #'.$first->id);
        $this->actingAs($tania)->get(route('orders.index', ['page' => 99]))->assertOk()->assertSee('No orders here');
        $this->actingAs($tania)->get(route('orders.index', ['filter' => 'processing']))->assertSee('1 order')->assertDontSee('Order #'.$first->id.' ');
        $this->actingAs($karim)->get(route('farmer.orders.index', ['filter' => 'placed']))->assertSee('13 orders');
        $this->actingAs($karim)->get(route('dashboard'))->assertSee('Orders received (13 new)');
        $this->assertSame('486.000', $this->stock($crop));
    }
}
