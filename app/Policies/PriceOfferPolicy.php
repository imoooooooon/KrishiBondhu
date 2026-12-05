<?php

namespace App\Policies;

use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\PriceOffer;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what in a bulk price negotiation (F3 spec §5). Laravel finds this class by name.
 *
 * - "My negotiations": any signed-in account (anyone can buy, IA.md §2; anyone who sells can receive offers).
 * - Opening one: any signed-in account on a published item that takes bulk offers, except the item's owner (403).
 *   Crops and farm supplies follow the same rule. A hidden or removed item is 404.
 * - One thread, and replying to it: its buyer and its seller only. Everyone else gets 404, so a guessed number
 *   reveals nothing. Whose TURN it is, is checked by NegotiationService on the locked row.
 * - Administrators get no automatic bypass here.
 */
class PriceOfferPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** Make a bulk offer on a crop listing or a farm-supply product. */
    public function open(User $user, CropListing|AgriculturalProduct $item): Response
    {
        if (! $item->isOpenForOffers()) {
            return Response::denyAsNotFound();
        }
        if ($user->id === $item->offerOwnerId()) {
            return Response::deny(__('You cannot make an offer on your own item.'));
        }

        return $item->acceptsBulkOffers()
            ? Response::allow()
            : Response::deny(__('This item is sold at the fixed price only. It does not take bulk offers.'));
    }

    public function view(User $user, PriceOffer $offer): Response
    {
        return $offer->isParticipant($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /** Counter, accept, decline or withdraw. */
    public function respond(User $user, PriceOffer $offer): Response
    {
        return $this->view($user, $offer);
    }
}
