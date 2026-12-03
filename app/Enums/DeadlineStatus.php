<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum DeadlineStatus: string
{
    case Open = 'open';
    case Handled = 'handled';
    case Missed = 'missed';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Handled => 'Handled',
            self::Missed => 'Missed',
            self::Dismissed => 'Dismissed',
        };
    }

    /** Still to act on: open, or missed but still to be handled late. */
    public function isPending(): bool
    {
        return $this === self::Open || $this === self::Missed;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
