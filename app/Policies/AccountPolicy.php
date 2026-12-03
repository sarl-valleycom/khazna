<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Account;
use App\Models\User;

/**
 * Balances and statements are for the owner and finance. Account managers
 * never see them, even though they may pick an account when recording a payment.
 */
class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::MoneyView);
    }

    public function view(User $user, Account $account): bool
    {
        return $this->viewAny($user)
            && ($user->office_id === null || $account->office_id === $user->office_id);
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::MoneyAdmin);
    }

    /** The History account is Khazna's own: renaming it or changing its type would make it look like real money. */
    public function update(User $user, Account $account): bool
    {
        return $user->hasCapability(Capability::MoneyAdmin) && ! $account->isHistorical();
    }
}
