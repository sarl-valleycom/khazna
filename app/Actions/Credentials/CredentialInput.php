<?php

namespace App\Actions\Credentials;

use App\Enums\CredentialKind;
use App\Enums\CredentialOwner;
use App\Enums\CredentialSensitivity;
use App\Models\Client;
use App\Models\Service;
use Illuminate\Validation\ValidationException;

/**
 * The fields of a credential a person may set, never its secret: that travels on its own,
 * as a #[SensitiveParameter], to CreateCredential or ChangeCredentialSecret.
 */
final class CredentialInput
{
    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function attributes(array $validated, Client $client): array
    {
        $serviceId = isset($validated['service_id']) ? (int) $validated['service_id'] : null;

        if ($serviceId !== null && ! Service::query()->whereKey($serviceId)->where('client_id', $client->id)->exists()) {
            throw ValidationException::withMessages(['service_id' => __('Choose one of this client\'s services.')]);
        }

        $text = fn (string $key): ?string => isset($validated[$key]) && trim((string) $validated[$key]) !== '' ? trim((string) $validated[$key]) : null;

        return [
            'service_id' => $serviceId,
            'label' => trim((string) $validated['label']),
            'kind' => CredentialKind::from((string) $validated['kind']),
            'url' => $text('url'),
            'username' => $text('username'),
            'owner' => CredentialOwner::from((string) ($validated['owner'] ?? CredentialOwner::Us->value)),
            'sensitivity' => CredentialSensitivity::from((string) ($validated['sensitivity'] ?? CredentialSensitivity::Normal->value)),
            'rotate_every_days' => isset($validated['rotate_every_days']) && $validated['rotate_every_days'] !== '' ? (int) $validated['rotate_every_days'] : null,
            'expires_on' => $text('expires_on'),
        ];
    }
}
