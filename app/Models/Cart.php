<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One persistent cart per account (F5). It holds no stock: lines are wishes until a seller group is confirmed as
 * an order (CheckoutService). `version` goes up on every change, so a form from an older tab is noticed.
 */
class Cart extends Model
{
    /** At most this many lines, so a cart order's total always fits the money columns (see the F5 migration). */
    public const MAX_LINES = 20;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('id');
    }
}
