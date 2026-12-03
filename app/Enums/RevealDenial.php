<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why a reveal was refused, in the order the checks run (VLT-09). */
#[TypeScript]
enum RevealDenial: string
{
    case NotConfigured = 'not_configured';
    case NoAccess = 'no_access';
    case TwoFactor = 'two_factor';
    case Password = 'password';
    case Reason = 'reason';
    case RateLimit = 'rate_limit';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::NotConfigured => 'Vault not configured',
            self::NoAccess => 'No vault access',
            self::TwoFactor => 'Two-factor authentication not enabled',
            self::Password => 'Password not confirmed',
            self::Reason => 'No reason given',
            self::RateLimit => 'Too many reveals in an hour',
            self::Error => 'Could not be decrypted',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
