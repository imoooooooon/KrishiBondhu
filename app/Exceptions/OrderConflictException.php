<?php

namespace App\Exceptions;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * An order step could not be applied because the order changed in the meantime (F5 spec §16): the buyer cancelled
 * while the seller started processing, or the page was opened before another change. Nothing was saved.
 * Laravel calls render() automatically: a 409 page with the reason and a link to the current order.
 */
class OrderConflictException extends RuntimeException
{
    public function __construct(public readonly Order $order, public readonly string $reason)
    {
        parent::__construct('The order changed: '.$reason);
    }

    public function render(Request $request): Response
    {
        return response()->view('orders.conflict', ['order' => $this->order, 'reason' => $this->reason], 409);
    }
}
