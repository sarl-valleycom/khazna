<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a monitor checks (MON-02). Each kind has its runner in App\Support\Monitoring. */
#[TypeScript]
enum MonitorKind: string
{
    case Http = 'http';
    case Ssl = 'ssl';
    case DnsMx = 'dns_mx';
    case DnsA = 'dns_a';
    case RdapExpiry = 'rdap_expiry';
    case AppStoreVersion = 'app_store_version';

    public function label(): string
    {
        return match ($this) {
            self::Http => 'Website answers',
            self::Ssl => 'SSL certificate',
            self::DnsMx => 'Email (MX records)',
            self::DnsA => 'Website address (A records)',
            self::RdapExpiry => 'Registry expiry (RDAP)',
            self::AppStoreVersion => 'App Store listing',
        };
    }

    /** How often it runs, in minutes. */
    public function defaultInterval(): int
    {
        return match ($this) {
            self::Http => 5,
            self::DnsMx, self::DnsA => 60,
            self::Ssl, self::RdapExpiry, self::AppStoreVersion => 720,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
