<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\User;

class SettingPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::SettingsManage);
    }

    public function update(User $user): bool
    {
        return $user->hasCapability(Capability::SettingsManage);
    }
}
