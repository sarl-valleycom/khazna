<?php

namespace App\Actions\Deadlines;

use App\Enums\DeadlineKind;
use App\Enums\DeadlineSource;
use App\Enums\DeadlineStatus;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Support\Deadlines\DefaultDeadlines;
use Carbon\CarbonImmutable;

/**
 * Gives a live service the deadlines of its kind (DL-01), with the dates the person entered
 * when it went live. A deadline without a date is left out: it shows as missing on the
 * deadlines page until someone enters it. Never adds a second pending deadline of a kind.
 */
class EnsureDefaultDeadlines
{
    /**
     * @param  array<string, string|null>  $dates  Deadline kind => Y-m-d, from the form.
     * @return list<ServiceDeadline> The deadlines created.
     */
    public function handle(Service $service, array $dates = []): array
    {
        $created = [];

        foreach (DefaultDeadlines::for($service) as $default) {
            $kind = $default['kind'];

            if (ServiceDeadline::query()->where('service_id', $service->id)->where('kind', $kind->value)->pending()->exists()) {
                continue;
            }

            $date = $default['automatic'] ? DefaultDeadlines::targetApiDate() : $this->date($dates[$kind->value] ?? null) ?? $this->teamDate($service, $kind);

            if ($date === null) {
                continue;
            }

            $created[] = ServiceDeadline::query()->create([
                'service_id' => $service->id,
                'kind' => $kind,
                'label' => $default['label'],
                'due_on' => $date->toDateString(),
                'recurs' => $default['recurs'],
                'source' => DeadlineSource::Manual,
                'status' => DeadlineStatus::Open,
            ]);
        }

        return $created;
    }

    private function date(?string $value): ?CarbonImmutable
    {
        return $value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::parse($value, 'Africa/Algiers') : null;
    }

    /** An iOS app joining a team we already pay the membership for takes the team's date (DL-04). */
    private function teamDate(Service $service, DeadlineKind $kind): ?CarbonImmutable
    {
        $team = TeamMembership::teamId($service);

        if ($kind !== DeadlineKind::StoreMembership || $team === null) {
            return null;
        }

        $sibling = TeamMembership::pendingFor($team)->where('service_id', '!=', $service->id)->orderBy('due_on')->first();

        return $sibling?->due_on;
    }
}
