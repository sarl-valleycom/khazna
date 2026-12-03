<?php

namespace App\Enums;

use App\Models\User;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Who may see a timeline event. Filtered in SQL from the viewer's capabilities, so an
 * event a user may not see never leaves the database.
 */
#[TypeScript]
enum EventAudience: string
{
    case General = 'general';
    case Billing = 'billing';
    case Vault = 'vault';
    case Owner = 'owner';

    public function label(): string
    {
        return match ($this) {
            self::General => 'Everyone',
            self::Billing => 'Billing',
            self::Vault => 'Vault',
            self::Owner => 'Owner',
        };
    }

    public function visibleTo(User $user): bool
    {
        return match ($this) {
            self::General => true,
            self::Billing => $user->hasCapability(Capability::BillingView),
            self::Vault => $user->hasCapability(Capability::VaultUse),
            self::Owner => $user->isOwner(),
        };
    }

    /** @return list<string> */
    public static function visibleValues(User $user): array
    {
        return array_values(array_map(
            fn (self $audience): string => $audience->value,
            array_filter(self::cases(), fn (self $audience): bool => $audience->visibleTo($user)),
        ));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
