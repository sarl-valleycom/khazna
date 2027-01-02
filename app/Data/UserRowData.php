<?php

namespace App\Data;

use App\Enums\Capability;
use App\Enums\Role;
use App\Models\User;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class UserRowData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public Role $role,
        public string $roleLabel,
        public ?int $officeId,
        public ?string $officeName,
        /** The only money account they see; null when they see every account of their office(s). */
        public ?int $ownAccountId,
        public ?string $ownAccountName,
        public bool $active,
        public bool $isSelf,
        /** vault.use by the flag; the owner has it by role (08.3). */
        public bool $vaultAccess,
        public bool $canUseVault,
        public bool $twoFactor,
    ) {}

    public static function fromUser(User $user, ?User $viewer = null): self
    {
        return new self(
            id: $user->id,
            name: $user->name,
            email: $user->email,
            role: $user->role,
            roleLabel: $user->role->label(),
            officeId: $user->office_id,
            officeName: $user->office?->name,
            ownAccountId: $user->own_account_id,
            ownAccountName: $user->ownAccount?->name,
            active: $user->active,
            isSelf: $viewer?->id === $user->id,
            vaultAccess: $user->vault_access,
            canUseVault: $user->hasCapability(Capability::VaultUse),
            twoFactor: $user->hasEnabledTwoFactorAuthentication(),
        );
    }
}
