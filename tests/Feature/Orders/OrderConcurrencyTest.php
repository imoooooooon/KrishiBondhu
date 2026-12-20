<?php

namespace Tests\Feature\Orders;

use App\Exceptions\CheckoutChangedException;
use App\Exceptions\OrderConflictException;
use App\Models\Cart;
use App\Models\CropListing;
use App\Models\Order;
use App\Models\PriceOffer;
use App\Models\Role;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\NegotiationService;
use App\Services\OrderService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * F5 spec §17 T10 and T13 with two REAL database connections and committed data (no RefreshDatabase: its open
 * transaction would hide each connection's rows from the other). Everything created here is deleted in tearDown.
 *
 * The "first writer" is a second connection that takes the same row locks the app takes and makes its change without
 * committing. The app's write on the default connection must wait for that lock (it gives up after 1 second here);
 * after the first writer commits, the app's retry re-checks the current rows and refuses what is no longer valid.
 */
class OrderConcurrencyTest extends TestCase
{
    /** @var list<User> */
    private array $users = [];

    private ?CropListing $crop = null;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--force' => true]); // no-op when the test database is already migrated
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        $karim = $this->user(Role::FARMER);
        $this->crop = CropListing::factory()->for($karim, 'farmer')->withBulk('5.000', '30.00')
            ->create(['quantity' => '10.000', 'price_per_unit' => '40.00'])->fresh();
    }

    protected function tearDown(): void
    {
        DB::connection('second')->rollBack(0);
        DB::disconnect('second');
        $ids = collect($this->users)->pluck('id');
        $orders = Order::query()->whereIn('buyer_id', $ids)->pluck('id');
        DB::table('order_status_events')->whereIn('order_id', $orders)->delete();
        DB::table('order_items')->whereIn('order_id', $orders)->delete();
        DB::table('delivery_arrangements')->whereIn('order_id', $orders)->delete();
        DB::table('orders')->whereIn('id', $orders)->delete();
        $offers = PriceOffer::query()->whereIn('buyer_id', $ids)->pluck('id');
        DB::table('price_offers')->whereIn('id', $offers)->update(['accepted_event_id' => null, 'agreed_unit_price' => null, 'agreed_at' => null, 'status' => 'declined', 'open_slot' => null, 'closed_at' => now()]);
        DB::table('price_offer_events')->whereIn('price_offer_id', $offers)->delete();
        DB::table('price_offers')->whereIn('id', $offers)->delete();
        Cart::query()->whereIn('buyer_id', $ids)->delete(); // its lines go with it
        if ($this->crop) {
            $this->crop->deliveryOptions()->delete();
            CropListing::withTrashed()->whereKey($this->crop->id)->forceDelete();
        }
        foreach ($this->users as $user) {
            $user->roles()->detach();
            $user->delete();
        }
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $user = User::factory()->create(['phone' => '0176'.random_int(1000000, 9999999)]);
        $user->roles()->attach(Role::where('slug', $role)->value('id'));

        return $this->users[] = $user;
    }

    /** The buyer's review of their cart group with Karim (built like the review page builds it). */
    private function cartReview(User $buyer, string $quantity): array
    {
        app(CartService::class)->add($buyer, $this->crop->fresh(), $quantity, (string) Str::uuid());

        return app(CheckoutService::class)->reviewCartGroup($buyer, 'crop-'.$this->crop->farmer_id);
    }

    private function assertBlocked(callable $write): void
    {
        try {
            $write();
            $this->fail('the write should have waited for the other connection\'s lock');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Lock wait timeout', $e->getMessage());
        }
    }

    /** An order row written directly on a connection (the other writer), with its line and event. */
    private function writeOrder($connection, User $buyer, string $quantity, array $extra = []): int
    {
        $id = $connection->table('orders')->insertGetId(array_merge([
            'buyer_id' => $buyer->id, 'seller_id' => $this->crop->farmer_id, 'catalog' => 'crop', 'source' => 'cart', 'status' => 'placed',
            'currency' => 'BDT', 'goods_subtotal' => '40.00', 'version' => 1, 'confirmation_token' => (string) Str::uuid(),
            'fingerprint' => str_repeat('0', 64), 'placed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
        $connection->table('order_items')->insert(['order_id' => $id, 'crop_listing_id' => $this->crop->id, 'item_name' => 'Potato',
            'unit_code' => 'kg', 'quantity' => $quantity, 'unit_price' => '40.00', 'line_subtotal' => '40.00']);
        $connection->table('order_status_events')->insert(['order_id' => $id, 'sequence' => 1, 'status' => 'placed', 'actor_id' => $buyer->id, 'created_at' => now()]);

        return $id;
    }

    public function test_t10_two_buyers_race_for_the_last_units(): void
    {
        $first = $this->user(Role::BUYER);
        $second = $this->user(Role::BUYER);
        $review = $this->cartReview($second, '6');
        $db = DB::connection('second');

        // Buyer 1's checkout: item row locked, 6 of the 10 kg taken, not committed yet.
        $db->beginTransaction();
        $db->table('crop_listings')->where('id', $this->crop->id)->lockForUpdate()->first();
        $this->writeOrder($db, $first, '6');
        $db->table('crop_listings')->where('id', $this->crop->id)->update(['quantity' => '4.000', 'version' => $this->crop->version + 1]);

        // Buyer 2 confirms 6 kg at the same moment: waits for the item lock…
        $confirm = fn () => app(CheckoutService::class)->confirm($second, $review['token'], $review);
        $this->assertBlocked($confirm);

        // …and after buyer 1 commits, sees only 4 kg left and gets no order.
        $db->commit();
        try {
            $confirm();
            $this->fail('the second buyer must not get the same units');
        } catch (CheckoutChangedException $e) {
            $this->assertStringContainsString('only 4 kg are available now', $e->problems[0]);
        }

        $this->assertSame('4.000', (string) $this->crop->fresh()->quantity);
        $this->assertSame([1, 0], [Order::query()->purchasedBy($first)->count(), Order::query()->purchasedBy($second)->count()]);
    }

    public function test_t10_two_conversions_of_one_agreement_make_one_order(): void
    {
        $buyer = $this->user(Role::BUYER);
        $karim = User::find($this->crop->farmer_id);
        [$deal] = app(NegotiationService::class)->open($buyer, $this->crop, '5', '35', (string) Str::uuid());
        app(NegotiationService::class)->respond($karim, $deal, 'accept', 1, (string) Str::uuid());
        $review = app(CheckoutService::class)->reviewAgreement($buyer, $deal->id);
        $db = DB::connection('second');

        // Tab 1 converts the agreement (item lock, order with price_offer_id, stock 10 -> 5), not committed yet.
        $db->beginTransaction();
        $db->table('crop_listings')->where('id', $this->crop->id)->lockForUpdate()->first();
        $winner = $this->writeOrder($db, $buyer, '5', ['source' => 'price_offer', 'price_offer_id' => $deal->id, 'goods_subtotal' => '175.00']);
        $db->table('crop_listings')->where('id', $this->crop->id)->update(['quantity' => '5.000', 'version' => $this->crop->version + 1]);

        // Tab 2 (its own review token) converts the same agreement: waits, then finds tab 1's order.
        $confirm = fn () => app(CheckoutService::class)->confirm($buyer, $review['token'], $review);
        $this->assertBlocked($confirm);
        $db->commit();
        [$order, $created] = $confirm();

        $this->assertSame([$winner, false], [$order->id, $created]);
        $this->assertSame(1, Order::query()->where('price_offer_id', $deal->id)->count());
        $this->assertSame('5.000', (string) $this->crop->fresh()->quantity, 'one deduction');
    }

    public function test_t13_processing_wins_over_a_simultaneous_cancellation(): void
    {
        $buyer = $this->user(Role::BUYER);
        $karim = User::find($this->crop->farmer_id);
        $review = $this->cartReview($buyer, '2');
        [$order] = app(CheckoutService::class)->confirm($buyer, $review['token'], $review);
        $db = DB::connection('second');

        // The farmer starts processing: order row locked and updated, not committed yet.
        $db->beginTransaction();
        $db->table('orders')->where('id', $order->id)->lockForUpdate()->first();
        $db->table('orders')->where('id', $order->id)->update(['status' => 'processing', 'version' => 2, 'processing_at' => now()]);
        $db->table('order_status_events')->insert(['order_id' => $order->id, 'sequence' => 2, 'status' => 'processing', 'actor_id' => $karim->id, 'created_at' => now()]);

        $cancel = fn () => app(OrderService::class)->cancel($buyer, $order, 1);
        $this->assertBlocked($cancel);
        $db->commit();
        try {
            $cancel();
            $this->fail('the cancellation must lose');
        } catch (OrderConflictException $e) {
            $this->assertStringContainsString('started processing', $e->reason);
        }

        $this->assertSame([Order::STATUS_PROCESSING, '8.000'], [$order->fresh()->status, (string) $this->crop->fresh()->quantity]);
        $this->assertSame(['placed', 'processing'], $order->events()->pluck('status')->all());
    }

    public function test_t13_cancellation_wins_over_a_simultaneous_start_of_processing(): void
    {
        $buyer = $this->user(Role::BUYER);
        $karim = User::find($this->crop->farmer_id);
        $review = $this->cartReview($buyer, '2');
        [$order] = app(CheckoutService::class)->confirm($buyer, $review['token'], $review);
        $db = DB::connection('second');

        // The buyer cancels in the app's lock order: item row, then the order; 2 kg go back. Not committed yet.
        $db->beginTransaction();
        $db->table('crop_listings')->where('id', $this->crop->id)->lockForUpdate()->first();
        $db->table('orders')->where('id', $order->id)->lockForUpdate()->first();
        $db->table('crop_listings')->where('id', $this->crop->id)->update(['quantity' => '10.000', 'version' => $this->crop->fresh()->version + 1]);
        $db->table('orders')->where('id', $order->id)->update(['status' => 'cancelled', 'version' => 2, 'cancelled_at' => now()]);
        $db->table('order_status_events')->insert(['order_id' => $order->id, 'sequence' => 2, 'status' => 'cancelled', 'actor_id' => $buyer->id, 'created_at' => now()]);

        $process = fn () => app(OrderService::class)->advance($karim, $order, Order::CATALOG_CROP, Order::STATUS_PROCESSING, 1);
        $this->assertBlocked($process);
        $db->commit();
        try {
            $process();
            $this->fail('processing must lose');
        } catch (OrderConflictException $e) {
            $this->assertStringContainsString('cancelled this order', $e->reason);
        }

        $this->assertSame([Order::STATUS_CANCELLED, '10.000'], [$order->fresh()->status, (string) $this->crop->fresh()->quantity]);
        $this->assertSame(['placed', 'cancelled'], $order->events()->pluck('status')->all());
    }
}
