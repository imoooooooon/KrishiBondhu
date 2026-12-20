<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to pay for an order online (F26, SRS "Payment"), in the provider's test environment.
 *
 *     started --> paid | failed | cancelled | review
 *
 * "paid" is set only after our server has asked the provider. "review" means money was taken but a person must look at
 * it, for example when the order was already paid. Every change goes through App\Services\PaymentService.
 */
class Payment extends Model
{
    public const STATUS_STARTED = 'started';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REVIEW = 'review';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    /** Money was taken and the result is written: nothing changes this attempt any more. */
    public function isSettled(): bool
    {
        return in_array($this->status, [self::STATUS_PAID, self::STATUS_REVIEW], true);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
