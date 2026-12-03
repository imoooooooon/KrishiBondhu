<?php

namespace Tests\Feature\Orders;

use App\Models\CropListing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Role;
use App\Models\User;
use App\Services\AgriculturalProductService;
use App\Services\CropListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\CropListings\CropListingHelpers;
use Tests\TestCase;

/**
 * F5 spec §1, §9, §13, §17 T03–T06, T09, T14, T17: review and confirmation of cart groups. Stock is taken once, at
 * confirmation, from the locked rows; a changed price, unit or cart needs a new review; a retry makes one order.
 */
class CheckoutTest extends TestCase
{
    use CropListingHelpers, OrderHelpers {
        OrderHelpers::farmer insteadof CropListingHelpers;
        OrderHelpers::buyer insteadof CropListingHelpers;
    }
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_the_demo_story_confirm_takes_stock_once_and_a_retry_changes_nothing(): void
    {
        $karim = $this->farmer();
        $crop = $this->crop($karim);
        $tania = $this->buyer();
        $version = $crop->version;

        $this->addToCart($tania, $crop, '2.500');
        $this->assertSame('12.500', $this->stock($crop), 'a cart line holds nothing');

        [$review, $token] = $this->reviewGroup($tania, $crop);
        $review->assertOk()->assertSee('2.5 kg')->assertSee('100.00')->assertSee('Confirm order')->assertSee('not added here');
        $this->assertSame('12.500', $this->stock($crop), 'a review holds nothing');

        $this->confirm($tania, $token)->assertRedirect()->assertSessionHas('status', 'Order placed. The stock is set aside for you; you can cancel until the seller starts processing.');
        $order = Order::firstOrFail();
        $this->assertSame([Order::STATUS_PLACED, '100.00', $tania->id, $karim->id, Order::CATALOG_CROP, Order::SOURCE_CART],
            [$order->status, $order->goods_subtotal, $order->buyer_id, $order->seller_id, $order->catalog, $order->source]);
        $this->assertSame(['10.000', $version + 1], [$this->stock($crop), $crop->fresh()->version]);
        $this->assertNull($this->line($tania, $crop), 'the bought line left the cart');

        // The same confirmation again (double tap, lost response): the same order, the same stock.
        $this->confirm($tania, $token)->assertRedirect(route('orders.show', $order))->assertSessionHas('status', 'This order was already placed from your earlier confirmation. Nothing was ordered twice.');
        $this->assertSame([1, '10.000', 1], [Order::count(), $this->stock($crop), $order->events()->count()]);

        $this->actingAs($tania)->get(route('orders.show', $order))->assertOk()->assertSee('Order #'.$order->id)->assertSee('Placed')->assertSee('Cancel order');
        $this->actingAs($karim)->get(route('farmer.orders.show', $order))->assertOk()->assertSee('Start processing')->assertSee('the buyer can no longer cancel');
        $this->actingAs($karim)->get(route('farmer.listings.show', $crop))->assertSee('10 kg');
    }

    public function test_t03_one_order_per_seller_group(): void
    {
        $nasrin = User::factory()->withRoles(Role::FARMER, Role::BUYER)->create();
        $karimCrop = $this->crop();
        $mituSupply = $this->supply();
        $nasrinsOwn = $this->crop($nasrin);

        $this->addToCart($nasrin, $karimCrop, '1');
        $this->addToCart($nasrin, $mituSupply, '2');
        $this->addToCart($nasrin, $nasrinsOwn, '1')->assertForbidden();

        [, $token] = $this->reviewGroup($nasrin, $mituSupply);
        $this->confirm($nasrin, $token);

        $order = Order::firstOrFail();
        $this->assertSame([Order::CATALOG_SUPPLY, $mituSupply->seller_id, 1], [$order->catalog, $order->seller_id, $order->items()->count()]);
        $this->assertNotNull($this->line($nasrin, $karimCrop), 'the other group stays in the cart');
        $this->assertSame('58.000', $this->stock($mituSupply));
        // Another seller cannot see this sale; the multi-role buyer's sales list does not show her own purchase.
        $this->actingAs($karimCrop->farmer)->get(route('farmer.orders.index'))->assertDontSee('Order #'.$order->id);
        $this->actingAs($nasrin)->get(route('farmer.orders.index'))->assertDontSee('Order #'.$order->id);
    }

    public function test_t04_one_short_line_stops_the_whole_group_until_it_is_fixed(): void
    {
        $karim = $this->farmer();
        $a = $this->crop($karim, ['crop_name' => 'Potato']);
        $b = $this->crop($karim, ['crop_name' => 'Onion', 'quantity' => '5']);
        $tania = $this->buyer();
        $this->addToCart($tania, $a, '2');
        $this->addToCart($tania, $b, '4');
        [, $token] = $this->reviewGroup($tania, $a);

        // Someone else buys 3 kg of onion before Tania confirms.
        $this->buy($this->buyer(), $b, '3');
        $this->confirm($tania, $token)->assertRedirect()->assertSessionHas('checkout_problems');
        $this->assertSame(['12.500', '2.000', 1], [$this->stock($a), $this->stock($b), Order::count()], 'neither line was taken');
        $this->assertNotNull($this->line($tania, $a));

        $this->actingAs($tania)->get(route('cart.show'))->assertSee('Only 2 kg available now. Lower the quantity.');
        $line = $this->line($tania, $b);
        $this->actingAs($tania)->patch(route('cart.items.update', $line), ['quantity' => '2', 'cart_version' => $line->cart->version]);
        [, $token] = $this->reviewGroup($tania, $a);
        $this->confirm($tania, $token)->assertSessionHasNoErrors();
        $this->assertSame(['10.500', '0.000'], [$this->stock($a), $this->stock($b)]);
        $this->assertSame(2, Order::query()->purchasedBy($tania)->firstOrFail()->items()->count());
    }

    public function test_t05_a_new_price_or_an_edited_cart_needs_a_new_review(): void
    {
        $karim = $this->farmer();
        $crop = CropListing::factory()->for($karim, 'farmer')->withPhotos()->create(['quantity' => '12.500', 'price_per_unit' => '40'])->fresh();
        $tania = $this->buyer();
        $this->addToCart($tania, $crop, '2');
        [, $token] = $this->reviewGroup($tania, $crop);

        $this->actingAs($karim)->patch(route('farmer.listings.update', $crop), $this->editForm($crop->fresh()->load('deliveryOptions'), ['price_per_unit' => '45']))->assertSessionHasNoErrors();
        $this->confirm($tania, $token)->assertSessionHas('checkout_problems', fn ($p) => str_contains($p[0], 'now costs ৳45 per kg (you reviewed ৳40)'));
        $this->assertSame(0, Order::count());

        // A new review shows ৳45; then the buyer edits the cart in another tab: the open review is out of date.
        [, $fresh] = $this->reviewGroup($tania, $crop);
        $line = $this->line($tania, $crop);
        $this->actingAs($tania)->patch(route('cart.items.update', $line), ['quantity' => '3', 'cart_version' => $line->cart->version]);
        $this->confirm($tania, $fresh)->assertSessionHas('checkout_problems');
        $this->assertSame(0, Order::count());

        [, $latest] = $this->reviewGroup($tania, $crop);
        $this->confirm($tania, $latest);
        $this->assertSame(['3.000', '45.00', '135.00'], [(string) OrderItem::first()->quantity, (string) OrderItem::first()->unit_price, (string) Order::first()->goods_subtotal]);
    }

    public function test_t06_buying_the_last_units_leaves_zero_and_shows_sold_out_on_both_catalogs(): void
    {
        $crop = $this->crop();
        $supply = $this->supply(null, ['stock_quantity' => '3']);

        $this->buy($this->buyer(), $crop, '12.5');
        $this->buy($this->farmer(), $supply, '3');

        $this->assertSame(['0.000', '0.000'], [$this->stock($crop), $this->stock($supply)]);
        $this->assertTrue($crop->fresh()->isPublished(), 'a sold-out lot keeps its listing and history');
        $late = $this->buyer();
        $this->actingAs($late)->get($crop->publicUrl())->assertSee('Sold out');
        $this->addToCart($late, $crop, '1')->assertSessionHasErrors('cart_quantity');
        $this->addToCart($late, $supply, '1')->assertSessionHasErrors('cart_quantity');
        $this->actingAs($late)->get($supply->publicUrl())->assertSee('out of stock');
    }

    public function test_t09_a_review_token_cannot_be_used_for_different_terms(): void
    {
        $crop = $this->crop();
        $tania = $this->buyer();
        $this->addToCart($tania, $crop, '1');
        [, $token] = $this->reviewGroup($tania, $crop);
        $this->confirm($tania, $token);

        // The token's saved review is replaced by different terms: refused, nothing new.
        $this->addToCart($tania, $crop, '2');
        [, $other] = $this->reviewGroup($tania, $crop);
        $reviews = session('checkout_reviews');
        $reviews[$token] = array_merge($reviews[$other], ['token' => $token]);
        $this->withSession(['checkout_reviews' => $reviews]);
        $this->confirm($tania, $token)->assertSessionHas('checkout_problems', fn ($p) => str_contains($p[0], 'different terms'));
        $this->assertSame(1, Order::count());

        // An expired or unknown review makes nothing.
        $this->confirm($tania, (string) Str::uuid())->assertSessionHas('checkout_problems');
        $this->assertSame(1, Order::count());
    }

    public function test_t14_owner_edits_respect_orders_that_can_still_be_cancelled(): void
    {
        $karim = $this->farmer();
        $crop = CropListing::factory()->for($karim, 'farmer')->withPhotos()->create(['quantity' => '12.5', 'price_per_unit' => '40'])->fresh();
        $openForm = $this->editForm($crop->fresh()->load('deliveryOptions'));
        $this->buy($this->buyer(), $crop, '2.5');

        // The owner's edit form opened before the order: refused (409), so it cannot overwrite the new stock.
        $this->actingAs($karim)->patch(route('farmer.listings.update', $crop), $openForm)->assertStatus(409);
        $this->assertSame('10.000', $this->stock($crop));

        // While 2.5 kg can still come back, the unit cannot change and the stock cap leaves room for it.
        $form = fn (array $o) => $this->editForm($crop->fresh()->load('deliveryOptions'), $o);
        $this->actingAs($karim)->patch(route('farmer.listings.update', $crop), $form(['unit_code' => 'tonne']))->assertSessionHasErrors('unit_code');
        $this->actingAs($karim)->patch(route('farmer.listings.update', $crop), $form(['quantity' => '1000000']))->assertSessionHasErrors('quantity');
        $this->actingAs($karim)->patch(route('farmer.listings.update', $crop), $form(['quantity' => '999997.5']))->assertSessionHasNoErrors();
        // A sold-out lot can be edited with 0.
        $this->actingAs($karim)->patch(route('farmer.listings.update', $crop), $form(['quantity' => '0']))->assertSessionHasNoErrors();

        // The same rules hold for F25's own service.
        $supply = $this->supply();
        $this->buy($this->buyer(), $supply, '10');
        $fresh = $supply->fresh()->load('deliveryOptions');
        try {
            app(AgriculturalProductService::class)->update($fresh, $fresh->version, ['unit_code' => 'kg'], $fresh->deliveryMethods());
            $this->fail('the unit must not change while orders can give stock back');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('unit_code', $e->errors());
        }
        $this->assertNotNull(app(CropListingService::class));
    }

    public function test_t17_exact_line_rounding_and_sum(): void
    {
        $karim = $this->farmer();
        $a = $this->crop($karim, ['crop_name' => 'A', 'price_per_unit' => '37.25']);
        $b = $this->crop($karim, ['crop_name' => 'B', 'price_per_unit' => '0.03', 'quantity' => '100']);
        $tania = $this->buyer();
        $this->addToCart($tania, $a, '2.125'); // 79.15625 -> 79.16
        $this->addToCart($tania, $b, '0.125'); // 0.00375  -> 0.00: less than one poisha, so it cannot be ordered

        [$review, $none] = $this->reviewGroup($tania, $a);
        $review->assertSee('79.16')->assertSee('B comes to less than one poisha. Increase the quantity.');
        $this->assertNull($none, 'no Confirm button for a line worth ৳0.00');
        $line = $this->line($tania, $b);
        $this->actingAs($tania)->patch(route('cart.items.update', $line), ['quantity' => '0.5', 'cart_version' => $line->cart->version]); // 0.015 -> 0.02
        [, $token] = $this->reviewGroup($tania, $a);
        $this->confirm($tania, $token);
        $order = Order::firstOrFail();
        $this->assertSame(['79.16', '0.02', '79.18'], [...$order->items->pluck('line_subtotal')->map(fn ($v) => (string) $v)->all(), (string) $order->goods_subtotal]);

        // The largest legal line fits the columns: 1,000,000 kg at ৳1,000,000.
        $big = $this->crop(null, ['quantity' => '1000000', 'price_per_unit' => '1000000']);
        $order = $this->buy($this->buyer(), $big, '1000000');
        $this->assertSame('1000000000000.00', (string) $order->goods_subtotal);
    }
}
