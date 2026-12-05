<?php

namespace App\Exceptions;

use App\Models\PriceOffer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * A negotiation reply or opening could not be applied, so nothing was saved (F3 spec §13, §16): the page was opened
 * before the other side answered (an older browser tab), the reply form was already used for something else, the
 * thread had already finished, or the item's terms changed. Thrown by NegotiationService.
 *
 * Laravel calls render() automatically: the person gets a 409 page with the reason and a link to the current thread,
 * so they decide again on up-to-date information. The reason never mentions the seller's private minimum.
 */
class NegotiationConflictException extends RuntimeException
{
    public function __construct(public readonly PriceOffer $offer, public readonly string $reason)
    {
        parent::__construct('The negotiation changed: '.$reason);
    }

    public function render(Request $request): Response
    {
        return response()->view('negotiations.conflict', [
            'offer' => $this->offer,
            'reason' => $this->reason,
        ], 409);
    }
}
