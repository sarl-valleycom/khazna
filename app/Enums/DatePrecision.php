<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How precisely a date is known: an event from years ago may only be known to the month or year. */
#[TypeScript]
enum DatePrecision: string
{
    case Exact = 'exact';
    case Day = 'day';
    case Month = 'month';
    case Year = 'year';

    public function label(): string
    {
        return match ($this) {
            self::Exact => 'Exact',
            self::Day => 'Day',
            self::Month => 'Month',
            self::Year => 'Year',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
