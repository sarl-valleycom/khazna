<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\ServiceType;
use App\Models\User;

class ServiceTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::CatalogManage);
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::CatalogManage);
    }

    public function update(User $user, ServiceType $type): bool
    {
        return $user->hasCapability(Capability::CatalogManage);
    }
}
