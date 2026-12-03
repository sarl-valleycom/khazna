<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum DeadlineRecurs: string
{
    case None = 'none';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Once',
            self::Yearly => 'Every year',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
