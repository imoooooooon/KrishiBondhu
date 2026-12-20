<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * An order was NOT placed because something changed since the buyer reviewed it, or it cannot be bought right now
 * (F5 spec §13, §16): a price, a unit, the cart, not enough stock, a hidden item, an expired review.
 * Nothing was saved and no stock moved. Laravel calls render(): the buyer goes back to the review page, which shows
 * the CURRENT terms and these problems, so they never buy at a price or quantity they have not seen.
 */
class CheckoutChangedException extends RuntimeException
{
    /** @param  list<string>  $problems */
    public function __construct(public readonly ?array $review, public readonly array $problems)
    {
        parent::__construct('The checkout changed: '.implode(' ', $problems));
    }

    public function render(Request $request): RedirectResponse
    {
        return redirect()->to(url()->previous(route('cart.show')))->with('checkout_problems', $this->problems)
            ->withInput($request->only('delivery_address')); // F4: not typed twice
    }
}
