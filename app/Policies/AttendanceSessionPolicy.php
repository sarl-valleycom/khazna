<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\User;

class AttendanceSessionPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canViewAttendance();
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }

    public function update(User $user): bool
    {
        return $user->hasCapability(Capability::AttendanceEdit);
    }

    /** Ending someone's running session from the presence page. */
    public function checkOut(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }

    public function delete(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }

    public function approve(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }
}
