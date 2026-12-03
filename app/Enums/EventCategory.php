<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The families of timeline events, used for filtering. */
#[TypeScript]
enum EventCategory: string
{
    case Relationship = 'relationship';
    case Communication = 'communication';
    case Billing = 'billing';
    case Service = 'service';
    case Technical = 'technical';
    case Support = 'support';
    case Commercial = 'commercial';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Relationship => 'Relationship',
            self::Communication => 'Communication',
            self::Billing => 'Billing',
            self::Service => 'Services',
            self::Technical => 'Technical',
            self::Support => 'Support',
            self::Commercial => 'Commercial',
            self::Internal => 'Internal notes',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
