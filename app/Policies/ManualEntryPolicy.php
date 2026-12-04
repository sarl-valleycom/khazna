<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\ManualEntry;
use App\Models\User;

class ManualEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::MoneyView);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Payroll is for people with the salary permission: the list hides salary entries from
     * everyone else, and so does every action on one (a crafted request included).
     */
    public function view(User $user, ManualEntry $entry): bool
    {
        return $this->viewAny($user)
            && ($user->office_id === null || ($entry->account->office_id ?? null) === $user->office_id)
            && ($user->can('view-salaries') || ! $entry->loadMissing('category')->isPayroll());
    }

    public function reverse(User $user, ManualEntry $entry): bool
    {
        return $this->view($user, $entry) && ! $entry->isReversed();
    }
}
