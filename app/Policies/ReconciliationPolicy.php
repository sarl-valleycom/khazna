<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Reconciliation;
use App\Models\User;

class ReconciliationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::MoneyView);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function adjust(User $user, Reconciliation $reconciliation): bool
    {
        return $this->viewAny($user)
            && $reconciliation->account?->isVisibleTo($user) === true;
    }
}
