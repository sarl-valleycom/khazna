<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;

/** Clients are shared: every user, in every office, can see and edit every client. */
class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Client $client): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Client $client): bool
    {
        return true;
    }

    public function delete(User $user, Client $client): bool
    {
        return true;
    }

    public function import(User $user): bool
    {
        return $user->isOwner() || $user->isFinance();
    }
}
