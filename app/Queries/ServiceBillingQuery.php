<?php

namespace App\Queries;

use App\Enums\Capability;
use App\Enums\ContractStatus;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Service;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\Money;
use App\Support\PaidThrough;
use Illuminate\Support\Collection;

/**
 * What pays for a service (BIL-06) and what it costs us (BIL-07). Someone without billing
 * access sees each contract's status and the paid-through date, never an amount or a due.
 */
class ServiceBillingQuery
{
    /**
     * @return list<array{contractId: int, name: string, cycleLabel: string, statusLabel: string, status: string, current: bool, soleService: bool, lines: string|null, amountCents: int|null, amountFormatted: string|null, paidThrough: string|null, nextDueOn: string|null, url: string|null}>
     */
    public function income(User $viewer, Service $service): array
    {
        $items = ContractItem::query()
            ->where('service_id', $service->id)
            ->whereHas('contract', fn ($query) => $query->where('client_id', $service->client_id))
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            return [];
        }

        $billing = $viewer->hasCapability(Capability::BillingView);
        $contracts = Contract::query()->whereKey($items->pluck('contract_id')->unique()->all())->with('client:id,name')->get()->keyBy('id');
        $paidThrough = PaidThrough::forContracts($contracts->values());
        $contractIds = $contracts->map(fn (Contract $contract): int => $contract->id)->all();
        $nextDues = $billing ? $this->nextDues($contractIds) : collect();
        $today = AlgerianDate::today();
        // Contracts that also bill something else: ending this service only removes its line.
        // Discounts and free lines alone do not count (EndServiceBilling decides the same way).
        $shared = ContractItem::query()
            ->whereIn('contract_id', $contractIds)
            ->current($today)
            ->where(fn ($query) => $query->whereNull('service_id')->orWhere('service_id', '!=', $service->id))
            ->groupBy('contract_id')
            ->havingRaw('SUM(amount_cents) > 0')
            ->pluck('contract_id')
            ->flip();

        return array_values($items->groupBy('contract_id')
            ->map(function (Collection $lines, int $contractId) use ($contracts, $billing, $paidThrough, $nextDues, $viewer, $today, $shared): array {
                /** @var Contract $contract */
                $contract = $contracts->get($contractId);
                $current = $lines->filter(fn (ContractItem $item): bool => $item->isCurrent($today));
                $shown = $current->isNotEmpty() ? $current : $lines->sortByDesc('id')->take(1);
                $amount = (int) $shown->sum('amount_cents');

                return [
                    'contractId' => $contract->id,
                    'name' => $contract->displayName(),
                    'cycleLabel' => $contract->cycle->label(),
                    'statusLabel' => $contract->status->label(),
                    'status' => $contract->status->value,
                    'current' => $current->isNotEmpty(),
                    'soleService' => $current->isNotEmpty() && ! $shared->has($contract->id),
                    'lines' => $billing ? $shown->map(fn (ContractItem $item): string => $item->quantity > 1 ? "{$item->quantity} × ".Money::fromCents($item->unit_amount_cents)->format() : Money::fromCents($item->amount_cents)->format())->implode(' + ') : null,
                    'amountCents' => $billing ? $amount : null,
                    'amountFormatted' => $billing ? Money::fromCents($amount)->format() : null,
                    'paidThrough' => ($paidThrough[$contract->id] ?? null)?->toDateString(),
                    'nextDueOn' => $billing ? $nextDues->get($contract->id) : null,
                    'url' => $viewer->can('view', $contract) ? '/contracts/'.$contract->id : null,
                ];
            })
            ->sortByDesc(fn (array $row): string => ($row['current'] ? '1' : '0').str_pad((string) $row['contractId'], 10, '0', STR_PAD_LEFT))
            ->values()
            ->all());
    }

    /**
     * Supplier lines that point to this service, with their yearly cost. Only for insights.margin.
     *
     * @return array{rows: list<array{supplierName: string, description: string, amountFormatted: string, cycleLabel: string, url: string|null}>, yearlyCents: int, yearlyFormatted: string}|null
     */
    public function cost(User $viewer, Service $service): ?array
    {
        if (! $viewer->can('viewCost', Service::class)) {
            return null;
        }

        $items = ContractItem::query()
            ->where('service_id', $service->id)
            ->current()
            ->whereHas('contract', fn ($query) => $query->whereNull('client_id')->where('status', '!=', ContractStatus::Canceled->value))
            ->with('contract.supplier:id,name')
            ->get();

        $yearly = 0;
        $rows = [];

        foreach ($items as $item) {
            $contract = $item->contract;

            if ($contract === null) {
                continue;
            }

            $months = $contract->cycle->months();
            $yearly += $contract->cycle === Cycle::Once ? 0 : intdiv($item->amount_cents * 12, max(1, $months));
            $rows[] = [
                'supplierName' => $contract->supplier->name ?? '',
                'description' => $item->description,
                'amountFormatted' => Money::fromCents($item->amount_cents)->format(),
                'cycleLabel' => $contract->cycle->label(),
                'url' => $viewer->can('view', $contract) ? '/contracts/'.$contract->id : null,
            ];
        }

        return ['rows' => $rows, 'yearlyCents' => $yearly, 'yearlyFormatted' => Money::fromCents($yearly)->format()];
    }

    /**
     * The earliest open due of each contract.
     *
     * @param  array<int, int>  $contractIds
     * @return Collection<int, string>
     */
    private function nextDues(array $contractIds): Collection
    {
        return Due::query()
            ->whereIn('contract_id', $contractIds)
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->whereNotNull('due_on')
            ->groupBy('contract_id')
            ->selectRaw('contract_id, MIN(due_on) AS next_due_on')
            ->pluck('next_due_on', 'contract_id')
            ->map(fn ($date): string => substr((string) $date, 0, 10));
    }
}
