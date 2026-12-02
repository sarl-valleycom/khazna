<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Client;
use App\Models\User;

/** Clients are shared: every user, in every office, sees every client. Editing depends on the role. */
class ClientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::ClientsView);
    }

    public function view(User $user, Client $client): bool
    {
        return $user->hasCapability(Capability::ClientsView);
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::ClientsManage);
    }

    public function update(User $user, Client $client): bool
    {
        return $user->hasCapability(Capability::ClientsManage);
    }

    public function delete(User $user, Client $client): bool
    {
        return $user->hasCapability(Capability::ClientsManage);
    }

    public function import(User $user): bool
    {
        return $user->hasCapability(Capability::ClientsImport);
    }

    /** NIF, NIS, RC, AI and RIB: read and written only with this. */
    public function viewLegal(User $user): bool
    {
        return $user->hasCapability(Capability::ClientsLegal);
    }

    /** Pin events and redact what was entered by mistake. */
    public function moderateTimeline(User $user): bool
    {
        return $user->hasCapability(Capability::AuditView);
    }

    /** Notes, interactions, follow-ups and past events. */
    public function annotate(User $user, ?Client $client = null): bool
    {
        return $user->hasCapability(Capability::NotesManage);
    }
}
