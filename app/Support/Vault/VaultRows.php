<?php

namespace App\Support\Vault;

use App\Enums\ServiceStatus;
use App\Models\Credential;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** The vault's lists for the Today page and the jobs (VLT-13, VLT-15). */
final class VaultRows
{
    /**
     * Credentials whose secret is due to be changed.
     *
     * @return Builder<Credential>
     */
    public static function rotationDue(CarbonImmutable $today): Builder
    {
        return Credential::query()->whereHas('client')->rotationDue($today);
    }

    /**
     * Credentials still held for services that ended: hand over or remove (VLT-15).
     *
     * @return Builder<Credential>
     */
    public static function ofEndedServices(): Builder
    {
        return Credential::query()
            ->whereHas('client')
            ->whereHas('service', fn (Builder $query) => $query->where('status', ServiceStatus::Ended->value));
    }

    /** @return array{id: int, label: string, clientId: int, clientName: string, serviceId: int|null, serviceName: string|null, dueOn: string|null, url: string} */
    public static function row(Credential $credential): array
    {
        return [
            'id' => $credential->id,
            'label' => $credential->label,
            'clientId' => $credential->client_id,
            'clientName' => $credential->client->name ?? '',
            'serviceId' => $credential->service_id,
            'serviceName' => $credential->service?->name,
            'dueOn' => $credential->rotationDueOn()?->toDateString(),
            'url' => self::url($credential),
        ];
    }

    /** Where the credential is listed: its service's Credentials tab, else its client's. */
    public static function url(Credential $credential): string
    {
        return $credential->service_id !== null
            ? "/services/{$credential->service_id}?tab=credentials"
            : "/clients/{$credential->client_id}?tab=credentials";
    }
}
