<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How a client came to us. */
#[TypeScript]
enum ClientSource: string
{
    case Referral = 'referral';
    case Crm = 'crm';
    case Website = 'website';
    case Social = 'social';
    case WalkIn = 'walk_in';
    case Existing = 'existing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Referral => 'Referral',
            self::Crm => 'CRM lead',
            self::Website => 'Website',
            self::Social => 'Social media',
            self::WalkIn => 'Walk-in',
            self::Existing => 'Existing before Khazna',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
