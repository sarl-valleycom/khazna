<?php

namespace App\Actions\Services;

use App\Enums\ContractStatus;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceTransition;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Canceling a contract proposes ending what only it was paying for (architecture 6): its live
 * services that no other running contract bills, ended as "not renewed". Khazna proposes, the
 * person confirms; services the person may not manage stay live, and the person is told.
 */
class EndContractServices
{
    public function __construct(private readonly ChangeServiceStatus $change) {}

    /**
     * The live services each client contract alone bills, keyed by contract id.
     *
     * @param  list<int>  $contractIds
     * @return array<int, list<Service>>
     */
    public function candidates(array $contractIds): array
    {
        if ($contractIds === []) {
            return [];
        }

        $items = ContractItem::query()
            ->whereIn('contract_id', $contractIds)
            ->current()
            ->whereNotNull('service_id')
            ->with(['contract:id,client_id', 'service' => fn ($query) => $query->live()->whereHas('client')])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            return [];
        }

        // Every running contract that still bills each of these services.
        $billers = ContractItem::query()
            ->whereIn('service_id', $items->pluck('service_id')->unique()->values()->all())
            ->current()
            ->whereHas('contract', fn ($query) => $query->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value]))
            ->get(['contract_id', 'service_id'])
            ->groupBy('service_id')
            ->map(fn (Collection $rows): array => $rows->pluck('contract_id')->map(fn ($id): int => (int) $id)->unique()->values()->all());

        $candidates = [];

        foreach ($items as $item) {
            $service = $item->service;
            $contract = $item->contract;

            if ($service === null || $contract === null || $contract->client_id === null || $service->client_id !== $contract->client_id) {
                continue;
            }

            if (array_diff($billers->get($service->id, []), [$contract->id]) !== []) {
                continue;
            }

            $candidates[$contract->id][$service->id] = $service;
        }

        return array_map(fn (array $services): array => array_values($services), $candidates);
    }

    /**
     * Run after the contract was canceled, in the same transaction.
     *
     * @return array{ended: list<string>, kept: list<string>} The services' names.
     */
    public function handle(User $actor, Contract $contract, ?string $reason, bool $end): array
    {
        $outcome = ['ended' => [], 'kept' => []];

        foreach ($this->candidates([$contract->id])[$contract->id] ?? [] as $service) {
            if (! $end || ! $actor->can('update', $service)) {
                $outcome['kept'][] = $service->name;

                continue;
            }

            $this->change->handle(
                $actor,
                $service,
                ServiceTransition::End,
                reason: $reason !== null ? __('Its contract was canceled: :reason', ['reason' => $reason]) : __('Its contract was canceled.'),
                endReason: ServiceEndReason::NotRenewed,
            );
            $outcome['ended'][] = $service->name;
        }

        return $outcome;
    }
}
