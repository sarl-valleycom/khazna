<?php

namespace App\Policies;

use App\Models\User;

class LeaveRequestPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canViewAttendance();
    }

    public function create(User $user): bool
    {
        return $user->isOwner();
    }

    public function delete(User $user): bool
    {
        return $user->isOwner();
    }
}
