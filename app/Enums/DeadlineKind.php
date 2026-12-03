<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A technical expiry at a provider (architecture AD-07), apart from the client's billing. */
#[TypeScript]
enum DeadlineKind: string
{
    case RegistryExpiry = 'registry_expiry';
    case HostingExpiry = 'hosting_expiry';
    case SslExpiry = 'ssl_expiry';
    case StoreMembership = 'store_membership';
    case StoreTargetApi = 'store_target_api';
    case Certificate = 'certificate';
    case License = 'license';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::RegistryExpiry => 'Registry expiry',
            self::HostingExpiry => 'Hosting expiry',
            self::SslExpiry => 'SSL certificate expiry',
            self::StoreMembership => 'Apple Developer membership',
            self::StoreTargetApi => 'Google Play target API',
            self::Certificate => 'Certificate',
            self::License => 'Licence or provider subscription',
            self::Custom => 'Other deadline',
        };
    }

    /** The question the activation form asks for this deadline's date. */
    public function dateLabel(): string
    {
        return match ($this) {
            self::RegistryExpiry => 'Registry expiry date',
            self::HostingExpiry => 'Hosting plan expiry date',
            self::SslExpiry => 'Certificate expiry date',
            self::StoreMembership => 'Apple Developer membership renewal date',
            self::StoreTargetApi => 'Google Play target API deadline',
            self::License => 'Provider subscription renewal date',
            default => 'Due date',
        };
    }

    /** What handling it means, for the timeline: "Domain renewed at the registrar until 10 Jan 2028". */
    public function handledPhrase(): string
    {
        return match ($this) {
            self::RegistryExpiry => 'renewed at the registrar',
            self::HostingExpiry => 'hosting renewed',
            self::SslExpiry => 'certificate renewed',
            self::StoreMembership => 'Apple Developer membership renewed',
            self::StoreTargetApi => 'target API updated',
            self::License => 'provider subscription renewed',
            default => 'handled',
        };
    }

    /** An expiry at a provider that the client's payment should cover (DL-05). */
    public function isProviderExpiry(): bool
    {
        return in_array($this, [self::RegistryExpiry, self::HostingExpiry, self::License], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
