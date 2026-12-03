<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a credential is (08.2). A pointer to an account kept elsewhere is a secure note (08.6). */
#[TypeScript]
enum CredentialKind: string
{
    case Login = 'login';
    case SshKey = 'ssh_key';
    case ApiKey = 'api_key';
    case RecoveryCodes = 'recovery_codes';
    case AuthCode = 'auth_code';
    case Certificate = 'certificate';
    case SecureNote = 'secure_note';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Login',
            self::SshKey => 'SSH key',
            self::ApiKey => 'API key',
            self::RecoveryCodes => 'Recovery codes',
            self::AuthCode => 'Transfer code',
            self::Certificate => 'Certificate',
            self::SecureNote => 'Secure note',
        };
    }

    /** Whether the secret is several lines (a key, codes, a note) rather than one password. */
    public function multiline(): bool
    {
        return in_array($this, [self::SshKey, self::RecoveryCodes, self::Certificate, self::SecureNote], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
