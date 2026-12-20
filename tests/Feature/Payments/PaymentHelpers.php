<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Orders\OrderHelpers;

/** Shared test data for the F26 tests. The provider is always faked: a request that is not faked fails the test. */
trait PaymentHelpers
{
    use OrderHelpers;

    protected function usePretendStore(): void
    {
        Http::preventStrayRequests();
        config(['services.sslcommerz.store_id' => 'pretend-store', 'services.sslcommerz.store_password' => 'pretend-password']);
    }

    /** 12.5 kg of potatoes at ৳40, collected: 500 + packaging 12.50 + platform 5 = 517.50. */
    protected function order(string $status = Order::STATUS_PROCESSING): Order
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

    protected function attempt(Order $order, string $status = Payment::STATUS_STARTED): Payment
    {
        $payment = (new Payment)->forceFill(['order_id' => $order->id, 'reference' => 'KB'.uniqid(), 'amount' => '517.50', 'status' => $status]);
        $payment->save();

        return $payment;
    }

    protected function paidAttempt(Order $order): Payment
    {
        $payment = (new Payment)->forceFill(['order_id' => $order->id, 'reference' => 'KB'.uniqid(), 'amount' => '517.50',
            'status' => Payment::STATUS_PAID, 'validation_id' => 'val-1', 'paid_at' => now()]);
        $payment->save();

        return $payment;
    }
}
