<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum AccountType: string
{
    case Cash = 'cash';
    case Ccp = 'ccp';
    case Bank = 'bank';
    case Other = 'other';

    /**
     * "History (before Khazna)": where payments made before Khazna existed are recorded,
     * so every payment keeps its ledger entry. No real money lives there: it is left out
     * of balances, the dashboard, the forecast, reports and every account picker.
     */
    case Historical = 'historical';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Ccp => 'CCP',
            self::Bank => 'Bank',
            self::Other => 'Other',
            self::Historical => 'History (before Khazna)',
        };
    }

    public function isHistorical(): bool
    {
        return $this === self::Historical;
    }

    /**
     * The types a person may give an account. History accounts are created by Khazna only.
     *
     * @return list<self>
     */
    public static function selectable(): array
    {
        return [self::Cash, self::Ccp, self::Bank, self::Other];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
