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
 * - "paid" is written in one place only, settle(), after the provider's own answer was compared with what we saved.
 */
class PaymentService
{
    public const BLOCKED_NOT_CONFIGURED = 'not_configured';

    public const BLOCKED_NO_TOTAL = 'no_total';

    public const BLOCKED_NOT_STARTED = 'not_started';

    public const BLOCKED_CANCELLED = 'cancelled';

    public const BLOCKED_PAID = 'paid';

    public const BLOCKED_REVIEW = 'review';

    public const BLOCKED_AMOUNT = 'amount';

    public function __construct(private readonly SslCommerzClient $gateway) {}

    /** Why this order cannot be paid online now (one of the constants above), or null when it can. */
    public function blocker(Order $order): ?string
    {
        $total = $order->deliveryArrangement?->total;
        $attempts = $order->payments()->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_REVIEW])->pluck('status');

        return match (true) {
            $attempts->contains(Payment::STATUS_PAID) => self::BLOCKED_PAID,
            $attempts->contains(Payment::STATUS_REVIEW) => self::BLOCKED_REVIEW, // money was taken: do not take more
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

    /**
     * The buyer came back by the success address, or the provider told our server directly (IPN). Both only say WHICH
     * payment to look at; the provider is asked what really happened.
     *
     * @return Payment|null null when we have no such attempt
     */
    public function confirm(string $reference, string $validationId): ?Payment
    {
        $payment = Payment::query()->where('reference', $reference)->first();
        if ($payment === null || $payment->isSettled() || $validationId === '') {
            return $payment;
        }

        try {
            return $this->settle($payment, $validationId, $this->gateway->validate($validationId));
        } catch (PaymentGatewayException $e) {
            // Not a failed payment: we simply do not know yet. It stays as it was, and the buyer can check again.
            Log::warning('Payment could not be checked', ['payment' => $payment->id, 'code' => $e->errorCode] + $e->context);

            return $payment;
        }
    }

    /**
     * The payment failed or the buyer cancelled it. Nothing is paid by this, so the message is believed as it is. It
     * only closes an attempt that is still open, and a later check can still find that the money was taken.
     */
    public function close(string $reference, string $status): ?Payment
    {
        Payment::query()->where('reference', $reference)->where('status', Payment::STATUS_STARTED)->update(['status' => $status]);

        return Payment::query()->where('reference', $reference)->first();
    }

    /**
     * "Check again": ask the provider about this attempt by our own reference.
     *
     * @throws PaymentGatewayException when the provider cannot be asked now
     */
    public function recheck(Payment $payment): Payment
    {
        if ($payment->isSettled()) {
            return $payment;
        }

        $found = $this->gateway->find($payment->reference);

        return match (true) {
            $found === null => $payment,
            $found['validation_id'] !== null && in_array($found['status'], ['VALID', 'VALIDATED'], true) => $this->settle($payment, $found['validation_id'], $this->gateway->validate($found['validation_id'])),
            $found['status'] === 'FAILED' => $this->close($payment->reference, Payment::STATUS_FAILED),
            in_array($found['status'], ['CANCELLED', 'EXPIRED', 'UNATTEMPTED'], true) => $this->close($payment->reference, Payment::STATUS_CANCELLED),
            default => $payment, // still being handled there
        };
    }

    /**
     * Compare the provider's answer with what we saved, and write the result. The order is locked first and the attempt
     * second, so the buyer's return and the provider's own message can arrive together and only one of them writes.
     */
    private function settle(Payment $payment, string $validationId, array $answer): Payment
    {
        // Not a finished payment, or a real one that belongs to another attempt (somebody reused its number).
        if (! $answer['valid'] || $answer['reference'] !== $payment->reference) {
            Log::warning('Payment check did not confirm the payment', ['payment' => $payment->id, 'valid' => $answer['valid']]);

            return $payment;
        }

        return DB::transaction(function () use ($payment, $validationId, $answer) {
            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->isSettled()) {
                return $locked; // the other message was first
            }

            // Money was taken. Anything unexpected goes to "review" for a person, never silently to "paid".
            $problem = match (true) {
                $answer['currency'] !== 'BDT', ! self::sameAmount($answer['amount'], $locked->amount) => 'amount_mismatch',
                $order->payments()->where('status', Payment::STATUS_PAID)->exists() => 'already_paid',
                $order->status === Order::STATUS_CANCELLED => 'order_cancelled',
                $answer['risky'] => 'risky',
                default => null,
            };
            if ($problem !== null) {
                Log::warning('Payment needs a person to check it', ['payment' => $locked->id, 'order' => $order->id, 'reason' => $problem]);
            }

            $locked->forceFill([
                'status' => $problem === null ? Payment::STATUS_PAID : Payment::STATUS_REVIEW, 'failure_code' => $problem, 'paid_at' => now(),
                'validation_id' => Str::limit($validationId, 80, ''), 'bank_transaction_id' => $answer['bank_transaction_id'], 'method' => $answer['method'],
            ])->save();

            return $locked;
        });
    }

    private static function sameAmount(string $fromProvider, string $saved): bool
    {
        return preg_match('/^\d{1,14}(\.\d+)?$/', $fromProvider) === 1 && BigDecimal::of($fromProvider)->isEqualTo($saved);
    }

    /** The reason in words for the buyer. */
    public static function message(string $blocker, Order $order): string
    {
        $crop = $order->catalog === Order::CATALOG_CROP;

        return match ($blocker) {
            self::BLOCKED_PAID => __('This order is already paid.'),
            self::BLOCKED_REVIEW => __('A payment for this order must be checked first. Do not pay again.'),
            self::BLOCKED_CANCELLED => __('A cancelled order cannot be paid.'),
            self::BLOCKED_NOT_STARTED => $crop
                ? __('You can pay online after the farmer starts processing the order.')
                : __('You can pay online after the seller starts processing the order.'),
            self::BLOCKED_AMOUNT => __('Only orders from ৳10 to ৳5,00,000 can be paid online. Settle this payment directly.'),
            default => __('Online payment is not available for this order. Settle the payment directly.'),
        };
    }
}
