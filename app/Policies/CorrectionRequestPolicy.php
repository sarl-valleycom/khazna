<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\User;

class CorrectionRequestPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }

    public function decide(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }
}
