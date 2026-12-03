<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Who may see and change an order (F5 spec §5). Laravel finds this class by name.
 *
 * - Purchases (orders.*): any signed-in account sees ITS OWN purchases; another account's order is 404.
 * - Received orders: crop orders in the farmer area (farmer.orders.*, Farmer role, otherwise 403), farm-supply orders
 *   in the seller area (seller.orders.*, Seller role, otherwise 403). Only the order's own seller; others 404.
 * - A multi-role account keeps the two sides apart: its purchases never appear among its sales, and the reverse.
 * - Administrators get no automatic bypass here.
 */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** The buyer's page; also used for cancelling (the state is checked by OrderService). */
    public function viewAsBuyer(User $user, Order $order): Response
    {
        return $order->isBuyer($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /** The received-orders list of one catalog. */
    public function receive(User $user, string $catalog): Response
    {
        $role = $catalog === Order::CATALOG_CROP ? Role::FARMER : Role::SELLER;

        return $user->hasRole($role) ? Response::allow() : Response::deny();
    }

    /** One received order, in the area of its own catalog. */
    public function viewAsSeller(User $user, Order $order, string $catalog): Response
    {
        $area = $this->receive($user, $catalog);
        if ($area->denied()) {
            return $area;
        }

        return $order->isSeller($user) && $order->catalog === $catalog ? Response::allow() : Response::denyAsNotFound();
    }
}
