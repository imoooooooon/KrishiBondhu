<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One dated step in an order's timeline (F5): placed, processing, completed or cancelled, and who did it. Append-only. */
class OrderStatusEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sequence' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** "You placed the order", "The seller started processing", … from the viewer's side, by role only. */
    public function describeFor(User $viewer, Order $order): string
    {
        $you = $this->actor_id === $viewer->id;
        $seller = $order->catalog === Order::CATALOG_CROP ? __('The farmer') : __('The seller');

        return match ($this->status) {
            Order::STATUS_PLACED => $you ? __('You placed the order') : __('The buyer placed the order'),
            Order::STATUS_PROCESSING => $you ? __('You started processing') : __(':party started processing', ['party' => $seller]),
            Order::STATUS_COMPLETED => $you ? __('You completed the order') : __(':party completed the order', ['party' => $seller]),
            default => $you ? __('You cancelled the order') : __('The buyer cancelled the order'),
        };
    }
}
