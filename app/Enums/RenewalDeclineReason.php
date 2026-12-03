<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RenewalDeclineReason: string
{
    case Price = 'price';
    case NotNeeded = 'not_needed';
    case Competitor = 'competitor';
    case ClosingBusiness = 'closing_business';
    case Unhappy = 'unhappy';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Price => 'Too expensive',
            self::NotNeeded => 'No longer needed',
            self::Competitor => 'Going to a competitor',
            self::ClosingBusiness => 'Closing the business',
            self::Unhappy => 'Not happy with us',
            self::Other => 'Other',
        };
    }

    /** What the services end as when the client does not renew. */
    public function endReason(): ServiceEndReason
    {
        return $this === self::Competitor ? ServiceEndReason::MovedToCompetitor : ServiceEndReason::NotRenewed;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
