<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum MonitorStatus: string
{
    case Unknown = 'unknown';
    case Up = 'up';
    case Warning = 'warning';
    case Down = 'down';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => 'Not checked yet',
            self::Up => 'Up',
            self::Warning => 'Warning',
            self::Down => 'Down',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
