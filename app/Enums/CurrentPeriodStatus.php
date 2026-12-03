<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What happened to the current billing period of a subscription that existed before Khazna. */
#[TypeScript]
enum CurrentPeriodStatus: string
{
    case PaidBeforeKhazna = 'paid_before_khazna';
    case PartlyPaid = 'partly_paid';
    case Unpaid = 'unpaid';

    public function label(): string
    {
        return match ($this) {
            self::PaidBeforeKhazna => 'Paid before Khazna',
            self::PartlyPaid => 'Partly paid before Khazna',
            self::Unpaid => 'Not paid yet',
        };
    }

    /** Paid or partly paid: something is recorded into the History account. */
    public function recordsHistory(): bool
    {
        return $this !== self::Unpaid;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
