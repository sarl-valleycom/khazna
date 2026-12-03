<?php

namespace App\Actions\Services;

use App\Enums\ManagedBy;
use App\Enums\ServiceKind;
use App\Models\Client;
use App\Models\Service;
use App\Support\Hostname;
use Illuminate\Validation\ValidationException;

/**
 * Turns the service form into stored attributes: the hostname normalized, the identifier
 * checked for its kind, the details validated by the kind's Data class (unknown keys
 * refused), and a "hosted on" link only to another service of the same client.
 */
final class ServiceAttributes
{
    /**
     * @param  array<string, mixed>  $input  Validated form input.
     * @return array<string, mixed>
     */
    public static function from(array $input, ServiceKind $kind, Client $client, ?Service $service = null): array
    {
        $attributes = [];

        if (array_key_exists('name', $input)) {
            $attributes['name'] = trim((string) $input['name']);
        }

        if (array_key_exists('hostname', $input)) {
            $attributes['hostname'] = self::hostname($input['hostname'], $kind);
        }

        if (array_key_exists('identifier', $input)) {
            $attributes['identifier'] = self::identifier($input['identifier'], $kind);
        }

        if (array_key_exists('details', $input)) {
            $details = $kind->detailsClass()::parseInput(is_array($input['details']) ? $input['details'] : [])->toStored();
            self::checkHostedOn($details, $client, $service);
            $attributes['details'] = $details;
        }

        foreach (['managed_by', 'supplier_id', 'description', 'warranty_until'] as $field) {
            if (array_key_exists($field, $input)) {
                $value = $input[$field];
                $attributes[$field] = match ($field) {
                    'managed_by' => ManagedBy::from((string) ($value ?? ManagedBy::Us->value)),
                    'supplier_id' => $value === null ? null : (int) $value,
                    'description' => is_string($value) && trim($value) !== '' ? trim($value) : null,
                    default => $value,
                };
            }
        }

        return $attributes;
    }

    public static function hostname(mixed $value, ServiceKind $kind): ?string
    {
        $host = Hostname::normalize(is_string($value) ? $value : null);

        if ($host === null) {
            return null;
        }

        if (! $kind->usesHostname()) {
            throw ValidationException::withMessages(['hostname' => __('This kind of service has no domain.')]);
        }

        if (! Hostname::isValid($host)) {
            throw ValidationException::withMessages(['hostname' => __('Enter a domain such as example.dz.')]);
        }

        return $host;
    }

    public static function identifier(mixed $value, ServiceKind $kind): ?string
    {
        $identifier = is_string($value) ? trim($value) : '';

        if ($identifier === '') {
            return null;
        }

        if ($kind->identifierLabel() === null) {
            throw ValidationException::withMessages(['identifier' => __('This kind of service has no identifier.')]);
        }

        $pattern = $kind->identifierPattern();

        if ($pattern !== null && preg_match($pattern, $identifier) !== 1) {
            throw ValidationException::withMessages(['identifier' => match ($kind) {
                ServiceKind::AndroidApp => __('A package name looks like com.example.app.'),
                ServiceKind::IosApp => __('A bundle ID looks like com.example.app.'),
                default => __('This identifier does not have the expected format.'),
            }]);
        }

        // Package names and bundle ids are case-sensitive in the stores, but people search in lowercase.
        return $kind->isApp() ? $identifier : mb_strtolower($identifier);
    }

    /** @param  array<string, mixed>  $details */
    private static function checkHostedOn(array $details, Client $client, ?Service $service): void
    {
        $hostedOn = $details['hosted_on_service_id'] ?? null;

        if ($hostedOn === null) {
            return;
        }

        $valid = $hostedOn !== $service?->id
            && Service::query()->whereKey($hostedOn)->where('client_id', $client->id)->exists();

        if (! $valid) {
            throw ValidationException::withMessages(['details.hosted_on_service_id' => __('Choose another service of this client.')]);
        }
    }
}
