<?php

namespace App\Policies;

use App\Models\Bid;
use App\Models\BulkRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with a bulk request (F2 spec §5). Laravel finds this class by name.
 *
 * - Posting a request and "My requests": any signed-in account (anyone can buy, IA.md §2).
 * - One request: its buyer always; a farmer while it still takes offers (the Open requests board);
 *   a farmer who sent an offer always (to see their own outcome). Everyone else gets 404, so the
 *   response does not even confirm that the request exists.
 * - Sending an offer: the Farmer role (otherwise 403), never on your own request (403).
 * - Closing and selecting an offer: the buyer only (others 404).
 * - Administrators get no automatic bypass here.
 */
class BulkRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** The farmer tabs (Open requests, My offers) need the Farmer role. */
    public function browseAsFarmer(User $user): bool
    {
        return $user->hasRole(Role::FARMER);
    }

    public function view(User $user, BulkRequest $request): Response
    {
        if ($request->isOwnedBy($user)) {
            return Response::allow();
        }

        if ($user->hasRole(Role::FARMER) && ($request->isAcceptingOffers() || $this->hasOffered($user, $request))) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    /** Send an offer. Whether the request still takes offers is checked by the service under the row lock. */
    public function bid(User $user, BulkRequest $request): Response
    {
        if (! $user->hasRole(Role::FARMER)) {
            return Response::deny(__('Only farmers can send offers.'));
        }

        if ($request->isOwnedBy($user)) {
            return Response::deny(__('You cannot send an offer on your own request.'));
        }

        return $this->view($user, $request);
    }

    /** Close the request or select an offer. */
    public function manage(User $user, BulkRequest $request): Response
    {
        return $request->isOwnedBy($user) ? Response::allow() : Response::denyAsNotFound();
    }

    private function hasOffered(User $user, BulkRequest $request): bool
    {
        return Bid::query()->where('bulk_request_id', $request->id)->sentBy($user)->exists();
    }
}
