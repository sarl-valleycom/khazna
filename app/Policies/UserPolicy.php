<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\User;

class UserPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::UsersManage);
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::UsersManage);
    }

    public function update(User $user, User $model): bool
    {
        return $user->hasCapability(Capability::UsersManage);
    }

    public function resetPassword(User $user, User $model): bool
    {
        return $user->hasCapability(Capability::UsersManage);
    }

    public function setPassword(User $user, User $model): bool
    {
        return $user->hasCapability(Capability::UsersManage);
    }

    public function delete(User $user, User $model): bool
    {
        return $user->hasCapability(Capability::UsersManage) && ! $user->is($model);
    }
}
