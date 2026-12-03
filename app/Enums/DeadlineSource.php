<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum DeadlineSource: string
{
    case Manual = 'manual';
    case Monitor = 'monitor';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Entered by hand',
            self::Monitor => 'From a monitor',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
