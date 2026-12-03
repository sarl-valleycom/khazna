<?php

namespace App\Actions\Credentials;

use App\Models\Credential;
use App\Models\Service;

/** What a credential event says on the timeline: its label, kind and service. Never its secret. */
final class CredentialEvent
{
    /** @return array<string, mixed> */
    public static function payload(Credential $credential): array
    {
        $service = $credential->service_id === null
            ? null
            : Service::query()->whereKey($credential->service_id)->value('name');

        return array_filter([
            'label' => $credential->label,
            'kind' => $credential->kind->value,
            'service' => $service,
        ], fn (mixed $value): bool => $value !== null);
    }
}
