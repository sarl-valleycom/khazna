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
 * Every credential a person revealed in the last 12 months (VLT-14), as a rotation checklist:
 * one line per credential, done once its secret changed after their last reveal, or once it
 * was removed.
 */
final class OffboardingReport
{
    /**
     * @return list<array{id: int, label: string, kind: string, clientId: int, client: string|null, serviceId: int|null, service: string|null, reveals: int, lastRevealedAt: string, rotatedAt: string|null, removed: bool, done: bool}>
     */
    public static function for(User $user, ?CarbonImmutable $now = null): array
    {
        $since = ($now ?? AlgerianDate::now())->utc()->subMonths(12);

        $reveals = CredentialAccessLog::query()
            ->where('user_id', $user->id)
            ->where('action', CredentialAction::Revealed->value)
            ->where('created_at', '>=', $since)
            ->selectRaw('credential_id, COUNT(*) AS reveals, MAX(created_at) AS last_revealed_at')
            ->groupBy('credential_id')
            ->get()
            ->keyBy('credential_id');

        if ($reveals->isEmpty()) {
            return [];
        }

        return array_values(Credential::withTrashed()
            ->whereKey($reveals->keys()->all())
            ->with(['client' => fn ($query) => $query->withTrashed()->select(['id', 'name']), 'service:id,name'])
            ->orderBy('client_id')
            ->orderBy('label')
            ->get()
            ->map(function (Credential $credential) use ($reveals): array {
                $row = $reveals->get($credential->id);
                $last = CarbonImmutable::parse((string) $row?->getAttribute('last_revealed_at'), 'UTC');
                $rotatedAfter = $credential->rotated_at !== null && $credential->rotated_at->greaterThan($last);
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
                    'lastRevealedAt' => $last->toIso8601String(),
                    'rotatedAt' => $credential->rotated_at?->toIso8601String(),
                    'removed' => $removed,
                    'done' => $rotatedAfter || $removed,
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
