<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /**
     * Determine whether the approved vendor has items in the given order.
     */
    public function viewForVendor(User $user, Order $order): bool
    {
        if (! $user->isApprovedVendor()) {
            return false;
        }

        return $order->items()
            ->where('vendor_id', $user->vendor->id)
            ->exists();
    }

    /**
     * Determine whether the approved vendor can manage fulfillment for the given order.
     */
    public function manageForVendor(User $user, Order $order): bool
    {
        return $this->viewForVendor($user, $order);
    }

    /**
     * Determine whether the customer owns the given order.
     */
    public function viewForCustomer(User $user, Order $order): bool
    {
        return $order->user_id !== null && $user->id === $order->user_id;
    }

    /**
     * Determine whether the customer can pay for or cancel the given order.
     */
    public function manageForCustomer(User $user, Order $order): bool
    {
        return $this->viewForCustomer($user, $order);
    }
}
