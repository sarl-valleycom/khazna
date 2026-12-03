<?php

namespace App\Support;

use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Service;
use Carbon\CarbonImmutable;

/**
 * The last day a client has paid for (BIL-05). For a recurring contract: the end of its
 * latest fully paid period, that is the day before the next period starts on the contract's
 * schedule (a 31 Jan monthly anchor bills 28 Feb then 31 Mar, so a paid 28 Feb period runs to
 * 30 Mar). For a service: the latest among the recurring contracts that currently bill it.
 * Money before Khazna counts: a period settled into the History account is paid.
 */
final class PaidThrough
{
    /** The last day covered by the period that starts on `$periodStart`, on a schedule anchored on `$anchor`. */
    public static function coveredUntil(CarbonImmutable $anchor, Cycle $cycle, CarbonImmutable $periodStart): ?CarbonImmutable
    {
        $months = $cycle->months();

        if ($months <= 0) {
            return null;
        }

        $anchor = $anchor->startOfDay();
        $offset = ($periodStart->year - $anchor->year) * 12 + ($periodStart->month - $anchor->month);
        // Floor division, so periods before the anchor (paid before Khazna) count back correctly.
        $step = intdiv($offset - (($offset % $months) + $months) % $months, $months);

        return CycleArithmetic::addMonths($anchor, ($step + 1) * $months)->subDay();
    }

    public static function forContract(Contract $contract): ?CarbonImmutable
    {
        return self::forContracts([$contract])[$contract->id] ?? null;
    }

    /**
     * Paid-through dates of many contracts in one query, keyed by contract id. One-time
     * contracts (projects) have none.
     *
     * @param  iterable<Contract>  $contracts
     * @return array<int, CarbonImmutable>
     */
    public static function forContracts(iterable $contracts): array
    {
        $recurring = [];

        foreach ($contracts as $contract) {
            if ($contract->cycle !== Cycle::Once) {
                $recurring[$contract->id] = $contract;
            }
        }

        if ($recurring === []) {
            return [];
        }

        $latest = Due::query()
            ->whereIn('contract_id', array_keys($recurring))
            ->where('status', DueStatus::Paid->value)
            ->whereNotNull('period')
            ->groupBy('contract_id')
            ->selectRaw('contract_id, MAX(period) AS latest_period')
            ->pluck('latest_period', 'contract_id');

        $dates = [];

        foreach ($latest as $contractId => $period) {
            $contract = $recurring[(int) $contractId];
            $until = self::coveredUntil($contract->starts_on, $contract->cycle, CarbonImmutable::parse((string) $period, 'Africa/Algiers'));

            if ($until !== null) {
                $dates[(int) $contractId] = $until;
            }
        }

        return $dates;
    }

    public static function forService(Service $service): ?CarbonImmutable
    {
        return self::forServices([$service->id])[$service->id] ?? null;
    }

    /**
     * Paid-through dates of many services, keyed by service id: the latest among the
     * recurring contracts whose current lines bill each one.
     *
     * @param  array<int, int>  $serviceIds
     * @return array<int, CarbonImmutable>
     */
    public static function forServices(array $serviceIds): array
    {
        if ($serviceIds === []) {
            return [];
        }

        $items = ContractItem::query()
            ->whereIn('service_id', $serviceIds)
            ->current()
            ->whereHas('contract', fn ($query) => $query->whereNotNull('client_id'))
            ->with('contract:id,cycle,starts_on,client_id')
            ->get(['id', 'contract_id', 'service_id']);

        $byContract = self::forContracts($items->pluck('contract')->filter()->unique('id')->values());
        $dates = [];

        foreach ($items as $item) {
            $date = $byContract[$item->contract_id] ?? null;
            $serviceId = (int) $item->service_id;

            if ($date !== null && (! isset($dates[$serviceId]) || $date->gt($dates[$serviceId]))) {
                $dates[$serviceId] = $date;
            }
        }

        return $dates;
    }
}
