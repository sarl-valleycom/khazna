<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where a client stands, computed from its contracts (and services from phase 06) by
 * RefreshClientLifecycle. Stored so lists can filter on it.
 */
#[TypeScript]
enum ClientLifecycle: string
{
    case Prospect = 'prospect';
    case Active = 'active';
    case Former = 'former';

    public function label(): string
    {
        return match ($this) {
            self::Prospect => 'Prospect',
            self::Active => 'Active',
            self::Former => 'Former',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
