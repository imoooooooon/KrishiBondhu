<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Orders\OrderHelpers;
use Tests\TestCase;

/** F26 slice 1: the buyer starts an online payment. The provider is always faked; no test leaves this computer. */
class StartPaymentTest extends TestCase
{
    use OrderHelpers, RefreshDatabase;

    private const PAGE = 'https://sandbox.sslcommerz.com/EasyCheckOut/testcde123';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.sslcommerz.store_id' => 'pretend-store', 'services.sslcommerz.store_password' => 'pretend-password']);
    }

    /** 12.5 kg of potatoes at ৳40, collected: 500 + packaging 12.50 + platform 5 = 517.50. */
    private function order(string $status = Order::STATUS_PROCESSING): Order
    {
        $order = $this->buy($this->buyer(), $this->crop(), '12.5');
        if ($status !== Order::STATUS_PLACED) {
            $this->advance($order->seller, $order, Order::STATUS_PROCESSING)->assertSessionHasNoErrors();
        }
        if ($status === Order::STATUS_COMPLETED) {
            $this->advance($order->seller, $order, Order::STATUS_COMPLETED)->assertSessionHasNoErrors();
        }

        return $order->fresh();
    }

    private function fakeProvider(array $answer = ['status' => 'SUCCESS', 'GatewayPageURL' => self::PAGE], int $http = 200): void
    {
        Http::fake(['sandbox.sslcommerz.com/*' => Http::response($answer, $http)]);
    }

    private function pay(Order $order, array $fields = []): TestResponse
    {
        return $this->actingAs($order->buyer)->from(route('orders.show', $order))->post(route('payments.store', $order), $fields);
    }

    public function test_the_buyer_is_sent_to_the_providers_page_and_the_attempt_is_saved_with_the_order_total(): void
    {
        $this->fakeProvider();
        $order = $this->order();

        $this->pay($order, ['amount' => '1', 'total_amount' => '1'])->assertRedirect(self::PAGE); // amounts from the browser are ignored

        $payment = Payment::query()->sole();
        $this->assertSame([$order->id, Payment::STATUS_STARTED, $order->deliveryArrangement->total], [$payment->order_id, $payment->status, $payment->amount]);
        $this->assertSame('517.50', $payment->amount);
        $this->assertSame(Order::STATUS_PROCESSING, $order->fresh()->status);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            && $r['total_amount'] === '517.50' && $r['currency'] === 'BDT' && $r['tran_id'] === $payment->reference
            && $r['success_url'] === route('payments.callback.success') && $r['ipn_url'] === route('payments.ipn'));
    }

    public function test_the_provider_gets_no_personal_details(): void
    {
        $this->fakeProvider();
        $order = $this->order();
        $this->pay($order);

        Http::assertSent(function (Request $r) use ($order) {
            foreach ([$order->buyer, $order->seller] as $person) {
                $this->assertStringNotContainsString($person->name, urldecode($r->body()));
                $this->assertStringNotContainsString($person->phone, $r->body());
            }

            return true;
        });
    }

    public function test_the_order_page_offers_payment_only_after_processing_starts(): void
    {
        $placed = $this->order(Order::STATUS_PLACED);
        $this->actingAs($placed->buyer)->get(route('orders.show', $placed))->assertOk()
            ->assertSee('You can pay online after the farmer starts processing the order.')->assertDontSee(route('payments.store', $placed));

        foreach ([Order::STATUS_PROCESSING, Order::STATUS_COMPLETED] as $status) {
            $order = $this->order($status);
            $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertOk()
                ->assertSeeInOrder(['Pay online', '517.50', 'no real money is taken'])->assertSee(route('payments.store', $order));
            $this->actingAs($order->seller)->get(route('farmer.orders.show', $order))->assertOk()->assertDontSee('Pay online');
        }
    }

    public function test_a_placed_or_cancelled_order_cannot_be_paid(): void
    {
        $order = $this->order(Order::STATUS_PLACED);
        $this->pay($order)->assertRedirect(route('orders.show', $order))->assertSessionHasErrors(['payment' => 'You can pay online after the farmer starts processing the order.']);

        $this->cancel($order->buyer, $order)->assertSessionHasNoErrors();
        $this->pay($order)->assertSessionHasErrors(['payment' => 'A cancelled order cannot be paid.']);
        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertDontSee('Pay online');
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_only_the_buyer_can_pay(): void
    {
        $order = $this->order();

        $this->actingAs($order->seller)->post(route('payments.store', $order))->assertNotFound();
        $this->actingAs($this->buyer())->post(route('payments.store', $order))->assertNotFound();
        auth()->logout();
        $this->post(route('payments.store', $order))->assertRedirect(route('login'));
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_paid_order_cannot_be_paid_again(): void
    {
        $order = $this->order();
        $this->paidAttempt($order);

        $this->pay($order)->assertSessionHasErrors(['payment' => 'This order is already paid.']);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_the_database_allows_one_paid_attempt_per_order(): void
    {
        $order = $this->order();
        $this->paidAttempt($order);

        $this->expectException(QueryException::class);
        $this->paidAttempt($order);
    }

    public function test_orders_outside_the_providers_limits_or_without_a_total_cannot_be_paid_online(): void
    {
        $order = $this->order();
        foreach (['9.99' => false, '10.00' => true, '500000.00' => true, '500000.01' => false] as $total => $allowed) {
            $order->deliveryArrangement->forceFill(['total' => $total, 'packaging_charge' => '0', 'platform_charge' => '0'])->save();
            $page = $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertOk();
            $allowed ? $page->assertSee(route('payments.store', $order)) : $page->assertSee('Only orders from ৳10 to ৳5,00,000')->assertDontSee(route('payments.store', $order));
        }

        $order->deliveryArrangement->delete(); // an order from before F4
        $this->pay($order)->assertSessionHasErrors('payment');
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_without_a_test_store_nothing_is_offered(): void
    {
        config(['services.sslcommerz.store_password' => '']);
        $order = $this->order();

        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertOk()->assertDontSee('Pay online')->assertSee('Not handled on the website yet');
        $this->pay($order)->assertSessionHasErrors('payment');
        Http::assertNothingSent();
    }

    public function test_when_the_provider_gives_no_usable_page_the_attempt_is_failed_and_the_buyer_stays_here(): void
    {
        $cases = [
            'invalid_credentials' => Http::response(['status' => 'FAILED', 'failedreason' => 'Store Credential Error Or Store is De-active']),
            'rejected' => Http::response(['status' => 'FAILED', 'failedreason' => 'Invalid amount']),
            'unreachable' => Http::response('', 503),
            'invalid_response' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sslcommerz.com.evil.example/pay']), // not the provider's site
        ];
        $answers = Http::fakeSequence('sandbox.sslcommerz.com/*');
        foreach ($cases as $answer) {
            $answers->pushResponse($answer);
        }

        foreach (array_keys($cases) as $code) {
            $order = $this->order();
            $this->pay($order)->assertRedirect(route('orders.show', $order))->assertSessionHasErrors('payment');
            $payment = $order->payments()->sole();
            $this->assertSame([Payment::STATUS_FAILED, $code], [$payment->status, $payment->failure_code]);
        }
    }

    public function test_a_failed_start_can_be_tried_again(): void
    {
        Http::fakeSequence('sandbox.sslcommerz.com/*')->pushFailedConnection()->push(['status' => 'SUCCESS', 'GatewayPageURL' => self::PAGE]);
        $order = $this->order();

        $this->pay($order)->assertSessionHasErrors('payment');
        $this->pay($order)->assertRedirect(self::PAGE);
        $this->assertSame([Payment::STATUS_STARTED, Payment::STATUS_FAILED], $order->payments()->pluck('status')->all());
        $this->assertSame(2, $order->payments()->distinct()->count('reference'));
    }

    private function paidAttempt(Order $order): Payment
    {
        $payment = (new Payment)->forceFill(['order_id' => $order->id, 'reference' => 'KB'.uniqid(), 'amount' => '517.50',
            'status' => Payment::STATUS_PAID, 'validation_id' => 'val-1', 'paid_at' => now()]);
        $payment->save();

        return $payment;
    }
}
