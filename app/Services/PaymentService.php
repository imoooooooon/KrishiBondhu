<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The rules for paying online (F26). Spec: docs/features/F26-online-payments.md.
 *
 * - Only the buyer, and only once the seller has started processing: such an order can no longer be cancelled, so no
 *   payment ever has to be given back because of a cancellation.
 * - The amount is the order's confirmed total (F4). It is never sent by the browser and never recalculated.
 * - Paying is optional and never changes the order's status, and the order's status never says that it was paid.
 */
class PaymentService
{
    public const BLOCKED_NOT_CONFIGURED = 'not_configured';

    public const BLOCKED_NO_TOTAL = 'no_total';

    public const BLOCKED_NOT_STARTED = 'not_started';

    public const BLOCKED_CANCELLED = 'cancelled';

    public const BLOCKED_PAID = 'paid';

    public const BLOCKED_AMOUNT = 'amount';

    public function __construct(private readonly SslCommerzClient $gateway) {}

    /** Why this order cannot be paid online now (one of the constants above), or null when it can. */
    public function blocker(Order $order): ?string
    {
        $total = $order->deliveryArrangement?->total;

        return match (true) {
            $order->payments()->where('status', Payment::STATUS_PAID)->exists() => self::BLOCKED_PAID,
            $order->status === Order::STATUS_CANCELLED => self::BLOCKED_CANCELLED,
            ! $this->gateway->isConfigured() => self::BLOCKED_NOT_CONFIGURED,
            $total === null => self::BLOCKED_NO_TOTAL, // placed before F4: no full amount was ever agreed
            BigDecimal::of($total)->isLessThan(config('payments.min_amount')),
            BigDecimal::of($total)->isGreaterThan(config('payments.max_amount')) => self::BLOCKED_AMOUNT,
            $order->isPlaced() => self::BLOCKED_NOT_STARTED,
            default => null,
        };
    }

    /**
     * Save a new attempt and open the provider's page for it.
     *
     * The order row is locked only while the attempt is saved, not while we wait for the provider. The attempt is saved
     * first, so a payment can never exist at the provider that we have no record of.
     *
     * @return string the address to send the buyer to
     */
    public function start(User $buyer, Order $order): string
    {
        $payment = DB::transaction(function () use ($buyer, $order) {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->isBuyer($buyer)) {
                throw (new ModelNotFoundException)->setModel(Order::class, [$order->id]);
            }
            if ($blocker = $this->blocker($locked)) {
                throw ValidationException::withMessages(['payment' => self::message($blocker, $locked)]);
            }

            $payment = (new Payment)->forceFill([
                'order_id' => $locked->id,
                'reference' => 'KB'.Str::upper(Str::random(24)), // random, so nobody can guess another buyer's payment
                'amount' => $locked->deliveryArrangement->total,
                'status' => Payment::STATUS_STARTED,
            ]);
            $payment->save();

            return $payment;
        });

        try {
            return $this->gateway->openPaymentPage($payment);
        } catch (PaymentGatewayException $e) {
            $payment->forceFill(['status' => Payment::STATUS_FAILED, 'failure_code' => $e->errorCode])->save();
            Log::warning('Payment page could not be opened', ['payment' => $payment->id, 'code' => $e->errorCode] + $e->context);

            throw ValidationException::withMessages(['payment' => __('The payment page could not be opened. No money was taken. Try again in a few minutes, or settle the payment directly.')]);
        }
    }

    /** The reason in words for the buyer. */
    public static function message(string $blocker, Order $order): string
    {
        $crop = $order->catalog === Order::CATALOG_CROP;

        return match ($blocker) {
            self::BLOCKED_PAID => __('This order is already paid.'),
            self::BLOCKED_CANCELLED => __('A cancelled order cannot be paid.'),
            self::BLOCKED_NOT_STARTED => $crop
                ? __('You can pay online after the farmer starts processing the order.')
                : __('You can pay online after the seller starts processing the order.'),
            self::BLOCKED_AMOUNT => __('Only orders from ৳10 to ৳5,00,000 can be paid online. Settle this payment directly.'),
            default => __('Online payment is not available for this order. Settle the payment directly.'),
        };
    }
}
