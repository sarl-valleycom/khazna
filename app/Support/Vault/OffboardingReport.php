<?php

namespace App\Support\Vault;

use App\Enums\Capability;
use App\Enums\CredentialAction;
use App\Enums\Role;
use App\Models\Credential;
use App\Models\CredentialAccessLog;
use App\Models\User;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;

/**
 * Every secret a person knew in the last 12 months (VLT-14), as a rotation checklist: the
 * ones they revealed, and the ones they typed in themselves (added or changed). One line per
 * credential, done once someone else changed its secret after the last time they saw or set
 * it, or once it was removed. A change they made themselves does not count: they know the
 * new value.
 */
final class OffboardingReport
{
    /**
     * @return list<array{id: int, label: string, kind: string, clientId: int, client: string|null, serviceId: int|null, service: string|null, reveals: int, typed: int, lastKnownAt: string, rotatedAt: string|null, removed: bool, done: bool}>
     */
    public static function for(User $user, ?CarbonImmutable $now = null): array
    {
        $since = ($now ?? AlgerianDate::now())->utc()->subMonths(12);
        $revealed = CredentialAction::Revealed->value;

        $known = CredentialAccessLog::query()
            ->where('user_id', $user->id)
            ->whereIn('action', [$revealed, CredentialAction::Created->value, CredentialAction::Rotated->value])
            ->where('created_at', '>=', $since)
            ->selectRaw(
                'credential_id, SUM(CASE WHEN action = ? THEN 1 ELSE 0 END) AS reveals, SUM(CASE WHEN action = ? THEN 0 ELSE 1 END) AS typed, MAX(id) AS last_id, MAX(created_at) AS last_at',
                [$revealed, $revealed],
            )
            ->groupBy('credential_id')
            ->get()
            ->keyBy('credential_id');

        if ($known->isEmpty()) {
            return [];
        }

        // The last change of secret by anyone else; log ids order rows written in the same second.
        $changedByOthers = CredentialAccessLog::query()
            ->whereIn('credential_id', $known->keys()->all())
            ->where('action', CredentialAction::Rotated->value)
            ->where('user_id', '<>', $user->id)
            ->selectRaw('credential_id, MAX(id) AS last_change_id')
            ->groupBy('credential_id')
            ->pluck('last_change_id', 'credential_id');

        return array_values(Credential::withTrashed()
            ->whereKey($known->keys()->all())
            ->with(['client' => fn ($query) => $query->withTrashed()->select(['id', 'name']), 'service:id,name'])
            ->orderBy('client_id')
            ->orderBy('label')
            ->get()
            ->map(function (Credential $credential) use ($known, $changedByOthers): array {
                $row = $known->get($credential->id);
                $lastKnownId = (int) $row?->getAttribute('last_id');
                $changed = (int) ($changedByOthers->get($credential->id) ?? 0) > $lastKnownId;
                $removed = $credential->deleted_at !== null;

                return [
                    'id' => $credential->id,
                    'label' => $credential->label,
                    'kind' => $credential->kind->label(),
                    'clientId' => $credential->client_id,
                    'client' => $credential->client?->name,
                    'serviceId' => $credential->service_id,
                    'service' => $credential->service?->name,
                    'reveals' => (int) $row?->getAttribute('reveals'),
                    'typed' => (int) $row?->getAttribute('typed'),
                    'lastKnownAt' => CarbonImmutable::parse((string) $row?->getAttribute('last_at'), 'UTC')->toIso8601String(),
                    'rotatedAt' => $credential->rotated_at?->toIso8601String(),
                    'removed' => $removed,
                    'done' => $changed || $removed,
                ];
            })
            ->all());
    }

    /** Whether this person could use the vault, from a set of their attributes. */
    public static function hadAccess(bool $active, mixed $role, bool $flag): bool
    {
        $role = $role instanceof Role ? $role : Role::tryFrom(is_string($role) ? $role : '');

        return $active && ($flag || ($role?->has(Capability::VaultUse) ?? false));
    }
}
