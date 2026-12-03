<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Office;
use App\Models\User;

class OfficePolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::OfficesManage);
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::OfficesManage);
    }

    public function update(User $user, Office $office): bool
    {
        return $user->hasCapability(Capability::OfficesManage);
    }
}
