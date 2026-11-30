<?php

namespace App\Policies;

use App\Models\Contract;
use App\Models\User;

class ContractPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Contract $contract): bool
    {
        return $this->canSee($user, $contract);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Contract $contract): bool
    {
        return $this->canSee($user, $contract);
    }

    /** Delivering, requesting and rebalancing milestones: anyone who can see the project. */
    public function manageMilestones(User $user, Contract $contract): bool
    {
        return $this->canSee($user, $contract);
    }

    public function changeStatus(User $user, Contract $contract): bool
    {
        return $this->canSee($user, $contract);
    }

    /** Contracts are company-wide; account managers only deal with live clients' contracts. */
    private function canSee(User $user, Contract $contract): bool
    {
        return ! $user->isAccountManager()
            || $contract->hasLiveClient();
    }
}
