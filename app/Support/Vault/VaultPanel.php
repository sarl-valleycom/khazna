<?php

namespace App\Support\Vault;

use App\Data\CredentialData;
use App\Data\VaultPanelData;
use App\Enums\Capability;
use App\Enums\CredentialKind;
use App\Enums\CredentialOwner;
use App\Enums\CredentialSensitivity;
use App\Models\Client;
use App\Models\Credential;
use App\Models\Service;
use App\Models\User;
use App\Support\AlgerianDate;

/** Builds the Credentials tab of a client or service page (VLT-05). */
final class VaultPanel
{
    public function __construct(private readonly VaultCipher $cipher) {}

    public function forClient(User $user, Client $client): VaultPanelData
    {
        $canUse = $user->hasCapability(Capability::VaultUse);
        $query = Credential::query()->where('client_id', $client->id);

        return $this->panel(
            $canUse ? array_values((clone $query)->with(['service:id,name', 'creator:id,name'])->orderBy('label')->get()->all()) : null,
            $canUse ? null : $query->count(),
            $canUse
                ? array_values($client->services()->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Service $service): array => ['id' => $service->id, 'name' => $service->name])->all())
                : [],
        );
    }

    public function forService(User $user, Service $service): VaultPanelData
    {
        $canUse = $user->hasCapability(Capability::VaultUse);
        $query = Credential::query()->where('service_id', $service->id);

        return $this->panel(
            $canUse
                ? array_values((clone $query)->with('creator:id,name')->orderBy('label')->get()
                    ->each(fn (Credential $credential) => $credential->setRelation('service', $service))->all())
                : null,
            $canUse ? null : $query->count(),
            $canUse ? [['id' => $service->id, 'name' => $service->name]] : [],
        );
    }

    /**
     * @param  list<Credential>|null  $credentials
     * @param  list<array{id: int, name: string}>  $services
     */
    private function panel(?array $credentials, ?int $count, array $services): VaultPanelData
    {
        $today = AlgerianDate::today();

        return new VaultPanelData(
            configured: $this->cipher->configured(),
            canUse: $credentials !== null,
            count: $credentials === null ? (int) $count : count($credentials),
            credentials: $credentials === null ? null : array_map(
                fn (Credential $credential): CredentialData => CredentialData::fromCredential($credential, $today),
                $credentials,
            ),
            services: $services,
            kinds: array_map(fn (CredentialKind $kind): array => [
                'value' => $kind->value,
                'label' => $kind->label(),
                'multiline' => $kind->multiline(),
            ], CredentialKind::cases()),
            owners: array_map(fn (CredentialOwner $owner): array => ['value' => $owner->value, 'label' => $owner->label()], CredentialOwner::cases()),
            sensitivities: array_map(fn (CredentialSensitivity $level): array => ['value' => $level->value, 'label' => $level->label()], CredentialSensitivity::cases()),
            showSeconds: (int) config('vault.show_seconds', 30),
            suggestedRotationDays: (int) config('vault.suggested_rotation_days', 180),
        );
    }
}
