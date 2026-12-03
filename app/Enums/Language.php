<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Language of messages and documents sent to a client. */
#[TypeScript]
enum Language: string
{
    case French = 'fr';
    case Arabic = 'ar';
    case English = 'en';
    /** Tumzabt, spoken in the M'zab valley (Ghardaïa). ISO 639-3: it has no two-letter code. */
    case Mozabite = 'mzb';

    public function label(): string
    {
        return match ($this) {
            self::French => 'French',
            self::Arabic => 'Arabic',
            self::English => 'English',
            self::Mozabite => 'Mozabite (Tumzabt)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
