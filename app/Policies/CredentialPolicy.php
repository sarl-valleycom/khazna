<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Credential;
use App\Models\User;

/**
 * The vault (08): people with vault.use see, add, edit and remove credentials. Revealing a
 * secret needs more (2FA, a recent password, a reason), checked by RevealCredential so that
 * every refusal is logged. People without vault.use only learn how many there are.
 */
class CredentialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::VaultUse);
    }

    public function view(User $user, Credential $credential): bool
    {
        return $user->hasCapability(Capability::VaultUse) && $credential->client()->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::VaultUse);
    }

    public function update(User $user, Credential $credential): bool
    {
        return $this->view($user, $credential);
    }

    public function delete(User $user, Credential $credential): bool
    {
        return $this->view($user, $credential);
    }

    /** The access log and offboarding reports (VLT-12, VLT-14). */
    public function audit(User $user): bool
    {
        return $user->hasCapability(Capability::VaultAudit);
    }
}
