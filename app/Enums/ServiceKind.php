<?php

namespace App\Enums;

use App\Data\ServiceDetails\AndroidAppDetails;
use App\Data\ServiceDetails\DomainDetails;
use App\Data\ServiceDetails\EmailDetails;
use App\Data\ServiceDetails\HostingDetails;
use App\Data\ServiceDetails\IosAppDetails;
use App\Data\ServiceDetails\MaintenanceDetails;
use App\Data\ServiceDetails\OtherDetails;
use App\Data\ServiceDetails\SeoMarketingDetails;
use App\Data\ServiceDetails\ServiceDetails;
use App\Data\ServiceDetails\SoftwareDetails;
use App\Data\ServiceDetails\WebAppDetails;
use App\Data\ServiceDetails\WebsiteDetails;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What a service is. A kind decides behavior and the fields a service of that kind has; the
 * catalog (service_types) holds the products of each kind and can grow without a deploy.
 * Adding a kind: a case here, its details class, and its defaults in the catalog.
 */
#[TypeScript]
enum ServiceKind: string
{
    case Domain = 'domain';
    case Hosting = 'hosting';
    case Email = 'email';
    case Website = 'website';
    case WebApp = 'web_app';
    case AndroidApp = 'android_app';
    case IosApp = 'ios_app';
    case Software = 'software';
    case Maintenance = 'maintenance';
    case SeoMarketing = 'seo_marketing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Domain => 'Domain',
            self::Hosting => 'Hosting',
            self::Email => 'Email',
            self::Website => 'Website',
            self::WebApp => 'Web app',
            self::AndroidApp => 'Android app',
            self::IosApp => 'iOS app',
            self::Software => 'Software',
            self::Maintenance => 'Maintenance',
            self::SeoMarketing => 'SEO and marketing',
            self::Other => 'Other',
        };
    }

    /** @return class-string<ServiceDetails> */
    public function detailsClass(): string
    {
        return match ($this) {
            self::Domain => DomainDetails::class,
            self::Hosting => HostingDetails::class,
            self::Email => EmailDetails::class,
            self::Website => WebsiteDetails::class,
            self::WebApp => WebAppDetails::class,
            self::AndroidApp => AndroidAppDetails::class,
            self::IosApp => IosAppDetails::class,
            self::Software => SoftwareDetails::class,
            self::Maintenance => MaintenanceDetails::class,
            self::SeoMarketing => SeoMarketingDetails::class,
            self::Other => OtherDetails::class,
        };
    }

    /** Services that live on a domain name: they are grouped by it on the client page. */
    public function usesHostname(): bool
    {
        return ! in_array($this, [self::AndroidApp, self::IosApp, self::Software], true);
    }

    /** What the identifier field holds for this kind, or null when it has none. */
    public function identifierLabel(): ?string
    {
        return match ($this) {
            self::AndroidApp => 'Package name',
            self::IosApp => 'Bundle ID',
            self::Hosting => 'Server or IP address',
            self::Software => 'Repository',
            self::Other => 'Identifier',
            default => null,
        };
    }

    /** The format an identifier must have, when the kind has a strict one. */
    public function identifierPattern(): ?string
    {
        return match ($this) {
            // com.example.app: at least two segments, each starting with a letter.
            self::AndroidApp => '/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z][A-Za-z0-9_]*)+$/',
            // com.example.App-Name: letters, digits, hyphens and dots.
            self::IosApp => '/^[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/',
            default => null,
        };
    }

    /** Apps come after domain-based services on the client page, the rest last. */
    public function isApp(): bool
    {
        return in_array($this, [self::AndroidApp, self::IosApp], true);
    }

    /** "Email – example.dz" for services on a domain, "Shop (Android)" for apps. */
    public function suggestedName(?string $hostname, ?string $base = null): string
    {
        return match (true) {
            $this->isApp() => trim(($base ?? 'App').' ('.($this === self::AndroidApp ? 'Android' : 'iOS').')'),
            $hostname !== null && $hostname !== '' => $this->label().' – '.$hostname,
            default => trim($this->label().($base !== null && $base !== '' ? ' – '.$base : '')),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
