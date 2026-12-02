<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\User;

class LeaveRequestPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canViewAttendance();
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }

    public function delete(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }
}
