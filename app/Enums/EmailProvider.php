<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum EmailProvider: string
{
    case Cpanel = 'cpanel';
    case GoogleWorkspace = 'google_workspace';
    case Microsoft365 = 'microsoft_365';
    case Zoho = 'zoho';
    case OwnServer = 'own_server';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cpanel => 'cPanel',
            self::GoogleWorkspace => 'Google Workspace',
            self::Microsoft365 => 'Microsoft 365',
            self::Zoho => 'Zoho Mail',
            self::OwnServer => 'Our own server',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
