<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Where a renewal stands with the client, kept on its due (architecture 4.3). Payment stays on the due. */
#[TypeScript]
enum RenewalState: string
{
    case Notified = 'notified';
    case Confirmed = 'confirmed';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Notified => 'Notified',
            self::Confirmed => 'Confirmed',
            self::Declined => 'Declined',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
