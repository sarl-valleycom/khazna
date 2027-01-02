<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Transfer;
use App\Models\User;

/**
 * For the owner and finance. A user restricted to an office sees a transfer only when both
 * its accounts are in that office; one restricted to their own account, when it is on either side.
 */
class TransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::MoneyView);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Transfer $transfer): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        $from = $transfer->from?->isVisibleTo($user) === true;
        $to = $transfer->to?->isVisibleTo($user) === true;

        return $user->isRestrictedToOwnAccount() ? $from || $to : $from && $to;
    }

    /** Reversing takes money back out of the destination, so it needs both accounts, not just one's own. */
    public function reverse(User $user, Transfer $transfer): bool
    {
        return $this->view($user, $transfer)
            && $transfer->from?->isVisibleTo($user) === true
            && $transfer->to?->isVisibleTo($user) === true
            && ! $transfer->isReversed();
    }
}
