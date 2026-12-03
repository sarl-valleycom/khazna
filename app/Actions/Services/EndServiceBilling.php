<?php

namespace App\Actions\Services;

use App\Actions\Contracts\ChangeContractStatus;
use App\Actions\Contracts\SaveContractLines;
use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\Cycle;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What ending a service does to what bills it (architecture 6). Khazna proposes, a person
 * confirms, and nothing changes money for someone who cannot see it:
 * - the only line of a running subscription (other lines, if any, are discounts or free): the
 *   contract is canceled when the person kept "cancel the contract" checked (its open future
 *   dues follow, as always);
 * - one line among several: the line stops and the amount is re-synced, so the next dues
 *   use the new total; dues already generated are offered for adjustment on the contract;
 * - a project, or a contract the person may not change: left as it is, and reported. The
 *   nightly job ending a scheduled service (no person) changes no contract either.
 */
class EndServiceBilling
{
    public function __construct(
        private readonly ChangeContractStatus $changeStatus,
        private readonly SaveContractLines $lines,
        private readonly TimelineWriter $timeline,
    ) {}

    /**
     * @return array{canceled: list<int>, amended: list<int>, kept: list<int>}
     */
    public function handle(?User $actor, Service $service, CarbonImmutable $date, bool $cancelContract): array
    {
        $outcome = ['canceled' => [], 'amended' => [], 'kept' => []];

        $contractIds = ContractItem::query()
            ->where('service_id', $service->id)
            ->current()
            ->distinct()
            ->pluck('contract_id');

        $contracts = Contract::query()
            ->whereKey($contractIds)
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])
            ->orderBy('id')
            ->get();

        foreach ($contracts as $contract) {
            $others = $contract->items()->current()->where(fn ($query) => $query->whereNull('service_id')->orWhere('service_id', '!=', $service->id))->get();

            // Projects bill milestones, and a supplier's contract is a cost decided on its own page.
            if ($contract->cycle === Cycle::Once || $contract->client_id !== $service->client_id) {
                $outcome['kept'][] = $contract->id;

                continue;
            }

            // Only discounts or free lines left: nothing would be billed, so it is the sole service.
            if ((int) $others->sum('amount_cents') <= 0) {
                if ($cancelContract && $actor?->can('changeStatus', $contract) === true) {
                    $this->changeStatus->handle($contract, ContractStatus::Canceled, __('Service ended: :name', ['name' => $service->name]));
                    $outcome['canceled'][] = $contract->id;
                } else {
                    $outcome['kept'][] = $contract->id;
                }

                continue;
            }

            if ($actor?->can('update', $contract) !== true) {
                $outcome['kept'][] = $contract->id;

                continue;
            }

            $amended = $this->lines->handle($contract, array_values($others->map(fn (ContractItem $item): array => [
                'id' => $item->id,
                'service_id' => $item->service_id,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_amount_cents' => $item->unit_amount_cents,
            ])->all()), $actor);

            if ($amended !== null) {
                $this->timeline->record(ClientEventType::ContractAmended, $contract->client_id, $contract, [
                    'changes' => ['amount_cents' => $amended['amount']],
                    'lines' => $amended['lines'],
                ], serviceId: $service->id, actor: $actor);
            }

            $outcome['amended'][] = $contract->id;
        }

        return $outcome;
    }
}
