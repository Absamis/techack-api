<?php

namespace App\Policies;

use App\Models\LogisticsErrand;
use App\Models\User;

class LogisticsErrandPolicy
{
    /**
     * Determine whether the user can view the logistics errand.
     */
    public function view(User $user, LogisticsErrand $errand): bool
    {
        if ($this->manage($user, $errand) || $user->isAdmin()) {
            return true;
        }

        return $errand->order !== null && $errand->order->user_id === $user->id;
    }

    /**
     * Determine whether the user can manage (assign runner, chat, update status, topup) the errand.
     */
    public function manage(User $user, LogisticsErrand $errand): bool
    {
        if ($user->id === $errand->user_id) {
            return true;
        }

        return $user->isApprovedVendor()
            && $errand->vendor_id !== null
            && $user->vendor->id === $errand->vendor_id;
    }

    /**
     * Determine whether the user is allowed to see the sensitive Peearns completion code.
     */
    public function viewCompletionCode(User $user, LogisticsErrand $errand): bool
    {
        if ($errand->order_id !== null) {
            return $errand->order !== null && $errand->order->user_id === $user->id;
        }

        return $user->id === $errand->user_id;
    }
}
