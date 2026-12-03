<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Whose account it is: one we opened for the client, or the client's own. */
#[TypeScript]
enum CredentialOwner: string
{
    case Us = 'us';
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Us => 'Ours',
            self::Client => 'The client\'s',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
