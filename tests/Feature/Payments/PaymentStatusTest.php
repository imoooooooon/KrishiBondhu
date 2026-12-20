<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** F26 slice 3: both sides of an order see whether it was paid online, on the order page and in the lists. */
class PaymentStatusTest extends TestCase
{
    use PaymentHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usePretendStore();
    }

    public function test_both_sides_see_a_paid_order_with_the_method(): void
    {
        $order = $this->order();
        $payment = $this->paidAttempt($order);
        $payment->forceFill(['method' => 'VISA-Dutch Bangla'])->save();

        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertOk()
            ->assertSeeInOrder(['Paid online', 'VISA-Dutch Bangla'])->assertSee(route('payments.show', $payment))->assertDontSee(route('payments.store', $order));
        $this->get(route('orders.index'))->assertSee('Paid online');

        $this->actingAs($order->seller)->get(route('farmer.orders.show', $order))->assertOk()
            ->assertSeeInOrder(['Paid online', 'VISA-Dutch Bangla'])->assertDontSee(route('payments.show', $payment)); // the result page is the buyer's
        $this->get(route('farmer.orders.index'))->assertSee('Paid online');
    }

    public function test_an_order_without_a_confirmed_payment_is_not_shown_as_paid(): void
    {
        $order = $this->order();
        foreach ([Payment::STATUS_STARTED, Payment::STATUS_FAILED, Payment::STATUS_CANCELLED] as $status) {
            $this->attempt($order, $status);
        }

        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertSee('Not paid online. Pay online below')->assertDontSee('badge--success');
        $this->get(route('orders.index'))->assertDontSee('Paid online');
        $this->actingAs($order->seller)->get(route('farmer.orders.show', $order))->assertSee('Not paid online. Settle the payment with the other side.');
        $this->get(route('farmer.orders.index'))->assertDontSee('Paid online');
    }

    public function test_a_payment_that_must_be_checked_is_never_called_paid(): void
    {
        $order = $this->order();
        $this->attempt($order, Payment::STATUS_REVIEW);

        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertSee('Payment being checked')->assertSee('Do not pay again.')->assertDontSee('Paid online');
        $this->actingAs($order->seller)->get(route('farmer.orders.show', $order))->assertSee('Payment being checked')->assertSee('Do not count it as paid yet.')->assertDontSee('Paid online');
        $this->get(route('farmer.orders.index'))->assertSee('Payment being checked');
    }

    public function test_a_paid_order_stays_paid_when_a_second_payment_must_be_checked(): void
    {
        $order = $this->order();
        $this->attempt($order, Payment::STATUS_REVIEW);
        $this->paidAttempt($order);

        $this->actingAs($order->seller)->get(route('farmer.orders.show', $order))->assertSee('Paid online')->assertDontSee('Payment being checked');
        $this->get(route('farmer.orders.index'))->assertSee('Paid online')->assertDontSee('Payment being checked');
    }

    public function test_a_cancelled_order_asks_for_no_payment(): void
    {
        $order = $this->order(Order::STATUS_PLACED);
        $this->cancel($order->buyer, $order)->assertSessionHasNoErrors();

        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertSee('Nothing to pay')->assertDontSee('Settle the payment');
    }

    public function test_the_list_asks_the_database_once_for_all_payments(): void
    {
        $order = $this->order();
        $this->paidAttempt($order);
        $second = $this->buy($order->buyer, $this->crop(), '1');
        $this->advance($second->seller, $second, Order::STATUS_PROCESSING);
        $this->paidAttempt($second);

        DB::enableQueryLog();
        $this->actingAs($order->buyer)->get(route('orders.index'))->assertOk();
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn ($query) => str_contains($query['query'], '`payments`')));
    }

    public function test_the_pages_are_in_bangla_too(): void
    {
        $order = $this->order();
        $this->paidAttempt($order);
        $order->buyer->forceFill(['locale' => 'bn'])->save();

        $this->actingAs($order->buyer->fresh())->get(route('orders.show', $order))->assertSee('অনলাইনে পরিশোধিত')->assertDontSee('Paid online');
    }
}
