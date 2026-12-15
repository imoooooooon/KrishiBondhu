<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\SpecialProduct;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may do what with special products (issue #71, an addition to F11). Same rules as MarketPricePolicy:
 *
 * - Recording and "My special products": the market price contributor role, otherwise 403.
 * - Correcting or withdrawing one: its own contributor only (another contributor gets 404), and only within
 *   SpecialProduct::CORRECTION_DAYS of recording it (later: 403 with the reason).
 * - The public page and the photo need no rule: anyone may see a special product until it is withdrawn
 *   (a withdrawn one is not found at all).
 * - Administrators get no automatic bypass here.
 */
class SpecialProductPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(Role::PRICE_CONTRIBUTOR);
    }

    public function update(User $user, SpecialProduct $special): Response
    {
        return $this->ownRecentEntry($user, $special);
    }

    public function delete(User $user, SpecialProduct $special): Response
    {
        return $this->ownRecentEntry($user, $special);
    }

    private function ownRecentEntry(User $user, SpecialProduct $special): Response
    {
        if (! $user->hasRole(Role::PRICE_CONTRIBUTOR)) {
            return Response::deny();
        }
        if ($user->id !== $special->contributor_id) {
            return Response::denyAsNotFound();
        }
        if (! $special->canStillChange()) {
            return Response::deny(__('This special product was recorded more than :days days ago and can no longer be changed.', [
                'days' => SpecialProduct::CORRECTION_DAYS,
            ]));
        }

        return Response::allow();
    }
}
