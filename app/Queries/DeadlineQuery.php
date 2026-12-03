<?php

namespace App\Queries;

use App\Enums\DeadlineKind;
use App\Enums\DeadlineStatus;
use App\Enums\MonitorKind;
use App\Enums\ServiceStatus;
use App\Models\Monitor;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Models\User;
use App\Support\Deadlines\DefaultDeadlines;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Deadlines still to act on, by how soon (DL-02): overdue, within 7, 30 and 90 days, and the
 * live services that still lack a date for one of their deadlines.
 */
class DeadlineQuery
{
    public const TABS = [
        'overdue' => 'Overdue',
        'week' => 'Within 7 days',
        'month' => 'Within 30 days',
        'quarter' => 'Within 90 days',
        'missing' => 'Missing dates',
    ];

    /**
     * @param  array{kind?: string|null, user?: int|null, client?: int|null}  $filters
     * @return Builder<ServiceDeadline>
     */
    public function pending(array $filters = []): Builder
    {
        $kind = $filters['kind'] ?? null;
        $client = $filters['client'] ?? null;
        $user = $filters['user'] ?? null;

        return ServiceDeadline::query()
            ->pending()
            ->ofLiveServices()
            ->when($kind !== null, fn (Builder $query) => $query->where('kind', $kind))
            ->when($client !== null, fn (Builder $query) => $query->whereHas('service', fn (Builder $service) => $service->where('client_id', $client)))
            ->when($user !== null, fn (Builder $query) => $query->where(fn (Builder $who) => $who
                ->where('assigned_to', $user)
                ->orWhere(fn (Builder $inherited) => $inherited->whereNull('assigned_to')->whereHas('service', fn (Builder $service) => $service->where('assigned_to', $user)))));
    }

    /**
     * @param  Builder<ServiceDeadline>  $query
     * @return Builder<ServiceDeadline>
     */
    public function inTab(Builder $query, string $tab, CarbonImmutable $today): Builder
    {
        $day = fn (int $days): string => $today->addDays($days)->toDateString();

        return match ($tab) {
            'overdue' => $query->whereDate('due_on', '<', $today->toDateString()),
            'week' => $query->whereDate('due_on', '>=', $today->toDateString())->whereDate('due_on', '<=', $day(7)),
            'month' => $query->whereDate('due_on', '>', $day(7))->whereDate('due_on', '<=', $day(30)),
            default => $query->whereDate('due_on', '>', $day(30))->whereDate('due_on', '<=', $day(90)),
        };
    }

    /**
     * @param  array{kind?: string|null, user?: int|null, client?: int|null}  $filters
     * @return array<string, int>
     */
    public function counts(array $filters, CarbonImmutable $today): array
    {
        $counts = [];

        foreach (array_keys(self::TABS) as $tab) {
            $counts[$tab] = $tab === 'missing'
                ? $this->missing($filters)->count()
                : $this->inTab($this->pending($filters), $tab, $today)->count();
        }

        return $counts;
    }

    /**
     * Overdue or due within 7 days, for Today and the sidebar.
     *
     * @return Builder<ServiceDeadline>
     */
    public function urgent(CarbonImmutable $today): Builder
    {
        return $this->pending()->whereDate('due_on', '<=', $today->addDays(7)->toDateString());
    }

    /**
     * The registry date each domain's RDAP monitor last read, keyed by deadline id, for the
     * registry expiry deadlines given.
     *
     * @param  Collection<int, ServiceDeadline>  $deadlines
     * @return array<int, string>
     */
    public function proposals(Collection $deadlines): array
    {
        $registry = $deadlines->filter(fn (ServiceDeadline $deadline): bool => $deadline->kind === DeadlineKind::RegistryExpiry);

        if ($registry->isEmpty()) {
            return [];
        }

        $read = Monitor::query()
            ->where('kind', MonitorKind::RdapExpiry->value)
            ->whereIn('service_id', $registry->pluck('service_id')->unique()->values()->all())
            ->get(['service_id', 'last_value'])
            ->mapWithKeys(fn (Monitor $monitor): array => [$monitor->service_id => $monitor->last_value['expires_on'] ?? null])
            ->filter(fn (mixed $date): bool => is_string($date));

        $proposals = [];

        foreach ($registry as $deadline) {
            if ($read->has($deadline->service_id)) {
                $proposals[$deadline->id] = (string) $read->get($deadline->service_id);
            }
        }

        return $proposals;
    }

    /**
     * Live services that lack a date for one of their kind's deadlines.
     *
     * @param  array{kind?: string|null, user?: int|null, client?: int|null}  $filters
     * @return Collection<int, array{serviceId: int, serviceName: string, clientId: int, clientName: string, kind: string, kindLabel: string, dateLabel: string}>
     */
    public function missing(array $filters = []): Collection
    {
        $client = $filters['client'] ?? null;
        $user = $filters['user'] ?? null;
        $services = Service::query()
            ->where('status', ServiceStatus::Active->value)
            ->whereHas('client')
            ->when($client !== null, fn (Builder $query) => $query->where('client_id', $client))
            ->when($user !== null, fn (Builder $query) => $query->where('assigned_to', $user))
            ->with(['client:id,name', 'deadlines' => fn ($query) => $query->whereIn('status', [DeadlineStatus::Open->value, DeadlineStatus::Missed->value, DeadlineStatus::Dismissed->value])])
            ->orderBy('name')
            ->get();

        $rows = collect();

        foreach ($services as $service) {
            $covered = DefaultDeadlines::coveredKinds($service, $service->deadlines);

            foreach (DefaultDeadlines::for($service) as $default) {
                $kind = $default['kind'];

                if ($default['automatic'] || (($filters['kind'] ?? null) !== null && $filters['kind'] !== $kind->value)
                    || in_array($kind, $covered, true)) {
                    continue;
                }

                $rows->push([
                    'serviceId' => $service->id,
                    'serviceName' => $service->name,
                    'clientId' => $service->client_id,
                    'clientName' => $service->client->name ?? '',
                    'kind' => $kind->value,
                    'kindLabel' => $kind->label(),
                    'dateLabel' => $kind->dateLabel(),
                ]);
            }
        }

        return $rows;
    }

    /** @return array<int, string> Names of the active users, by id. */
    public static function userNames(): array
    {
        return User::query()->where('active', true)->orderBy('name')->pluck('name', 'id')->map(fn ($name): string => (string) $name)->all();
    }
}
