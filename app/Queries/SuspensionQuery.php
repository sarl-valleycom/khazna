<?php

namespace App\Queries;

use App\Enums\Direction;
use App\Enums\DueStatus;
use App\Enums\ServiceStatus;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Service;
use App\Models\Setting;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Live services whose contract has a due unpaid for at least N days (SUS-01, a setting,
 * 30 by default). Khazna lists them and prefills the suspension; it never suspends.
 */
class SuspensionQuery
{
    public static function thresholdDays(): int
    {
        return max(1, (int) Setting::current(Setting::SUSPENSION_AFTER_DAYS, '30'));
    }

    /**
     * @param  list<int>|null  $serviceIds  Only these services.
     * @return Collection<int, array{service: Service, due: Due, days: int}> Most overdue first.
     */
    public function candidates(?CarbonImmutable $today = null, ?array $serviceIds = null): Collection
    {
        $today ??= AlgerianDate::today();
        $limit = $today->subDays(self::thresholdDays())->toDateString();

        $dues = Due::query()
            ->where('direction', Direction::In->value)
            ->whereNotNull('contract_id')
            ->whereNotNull('client_id')
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->whereDate('due_on', '<=', $limit)
            ->whereHas('client')
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        if ($dues->isEmpty()) {
            return collect();
        }

        // The oldest overdue due of each contract.
        $oldest = $dues->groupBy('contract_id')->map(fn (Collection $group): ?Due => $group->first());

        $items = ContractItem::query()
            ->whereIn('contract_id', $oldest->keys()->all())
            ->current()
            ->whereNotNull('service_id')
            ->when($serviceIds !== null, fn ($query) => $query->whereIn('service_id', $serviceIds))
            ->with(['service' => fn ($query) => $query->where('status', ServiceStatus::Active->value)->with('client:id,name')])
            ->get();

        $rows = [];

        foreach ($items as $item) {
            $service = $item->service;
            $due = $oldest->get($item->contract_id);

            if ($service === null || $due === null || $due->client_id !== $service->client_id || $due->due_on === null) {
                continue;
            }

            $current = $rows[$service->id] ?? null;

            if ($current === null || $due->due_on->toDateString() < (string) $current['due']->due_on?->toDateString()) {
                $rows[$service->id] = [
                    'service' => $service,
                    'due' => $due,
                    'days' => AlgerianDate::daysBetween($due->due_on, $today),
                ];
            }
        }

        return collect(array_values($rows))->sortByDesc('days')->values();
    }

    /** The reason the suspend form starts with, which also tells the client why. */
    public function reasonFor(Service $service, ?CarbonImmutable $today = null): ?string
    {
        $row = $this->candidates($today, [$service->id])->first();

        if ($row === null) {
            return null;
        }

        return __('Suspended for non-payment: the amount due on :date is :days days overdue. The service resumes once it is paid.', [
            'date' => $row['due']->due_on?->format('d/m/Y'),
            'days' => $row['days'],
        ]);
    }
}
