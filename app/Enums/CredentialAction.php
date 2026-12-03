<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an access-log row records (VLT-10). */
#[TypeScript]
enum CredentialAction: string
{
    case Created = 'created';
    case Revealed = 'revealed';
    case Updated = 'updated';
    case Rotated = 'rotated';
    case Deleted = 'deleted';
    case Denied = 'denied';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::Revealed => 'Revealed',
            self::Updated => 'Edited',
            self::Rotated => 'Secret changed',
            self::Deleted => 'Removed',
            self::Denied => 'Refused',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
