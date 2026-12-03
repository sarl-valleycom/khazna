<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Who controls the account at the provider: the registrar, the host, the store. */
#[TypeScript]
enum ManagedBy: string
{
    case Us = 'us';
    case Client = 'client';
    case ThirdParty = 'third_party';

    public function label(): string
    {
        return match ($this) {
            self::Us => 'Us',
            self::Client => 'The client',
            self::ThirdParty => 'A third party',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
