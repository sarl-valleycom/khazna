<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Ccp = 'ccp';
    case Baridimob = 'baridimob';
    case BankTransfer = 'bank_transfer';
    case Other = 'other';

    /** A payment made before Khazna existed. Only ever recorded into a History account. */
    case Historical = 'historical';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Ccp => 'CCP',
            self::Baridimob => 'BaridiMob',
            self::BankTransfer => 'Bank transfer',
            self::Other => 'Other',
            self::Historical => 'Paid before Khazna',
        };
    }

    /**
     * The methods a person picks when recording a payment. "Paid before Khazna" has its own action.
     *
     * @return list<self>
     */
    public static function recordable(): array
    {
        return [self::Cash, self::Ccp, self::Baridimob, self::BankTransfer, self::Other];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
