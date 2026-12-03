<?php

namespace App\Actions\Deadlines;

use App\Enums\DeadlineKind;
use App\Enums\ServiceKind;
use App\Models\Service;
use App\Models\ServiceDeadline;
use Illuminate\Database\Eloquent\Builder;

/**
 * One Apple Developer membership covers every app on the team (DL-04): the apps' membership
 * deadlines are found through the team id in their details.
 */
final class TeamMembership
{
    public static function teamId(Service $service): ?string
    {
        if ($service->kind !== ServiceKind::IosApp || ! is_array($service->details)) {
            return null;
        }

        $team = $service->details['apple_team_id'] ?? null;

        return is_string($team) && $team !== '' ? $team : null;
    }

    /** @return Builder<ServiceDeadline> The team's pending membership deadlines, on live apps. */
    public static function pendingFor(string $teamId): Builder
    {
        $apps = Service::query()
            ->where('kind', ServiceKind::IosApp->value)
            ->live()
            ->get(['id', 'kind', 'details'])
            ->filter(fn (Service $service): bool => self::teamId($service) === $teamId)
            ->pluck('id')
            ->all();

        return ServiceDeadline::query()
            ->where('kind', DeadlineKind::StoreMembership->value)
            ->whereIn('service_id', $apps)
            ->pending();
    }
}
