<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\User;

class AttendanceSettingPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canViewAttendance();
    }

    public function update(User $user): bool
    {
        return $user->hasCapability(Capability::TeamManage);
    }
}
