<?php

namespace App\Queries;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Enums\RenewalState;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\DueReminder;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\PaidThrough;
use App\Support\Renewals\NextRenewal;
use App\Support\Renewals\Renewal;
use App\Support\Renewals\RenewalLadder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Every running subscription's next renewal within the horizon (REN-02), with where it
 * stands with the client and whether the ladder says to contact them today (REN-03).
 * A handful of queries for all contracts, whatever their number.
 */
class RenewalQuery
{
    public const HORIZON_DAYS = 90;

    public function __construct(private readonly NextRenewal $next) {}

    /** @return Collection<int, Renewal> Soonest first. */
    public function upcoming(User $viewer, ?CarbonImmutable $today = null, int $horizonDays = self::HORIZON_DAYS): Collection
    {
        $today ??= AlgerianDate::today();

        $contracts = Contract::query()
            ->visibleTo($viewer)
            ->whereNotNull('client_id')
            ->whereHas('client')
            ->where('status', ContractStatus::Active->value)
            ->where('type', ContractType::SaasRenewal->value)
            ->where('cycle', '!=', Cycle::Once->value)
            ->with('client:id,name,code,phone,preferred_language')
            ->orderBy('id')
            ->get();

        if ($contracts->isEmpty()) {
            return collect();
        }

        $ids = array_values($contracts->map(fn (Contract $contract): int => $contract->id)->all());
        $openDues = Due::query()
            ->whereIn('contract_id', $ids)
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->whereNotNull('due_on')
            ->orderBy('due_on')
            ->orderBy('id')
            ->get()
            ->groupBy('contract_id')
            ->map(fn (Collection $dues): ?Due => $dues->first());
        $paidThrough = PaidThrough::forContracts($contracts);
        $services = $this->services($ids);
        $limit = $today->addDays($horizonDays)->toDateString();

        $renewals = [];

        foreach ($contracts as $contract) {
            /** @var Due|null $due */
            $due = $openDues->get($contract->id);
            $on = $this->next->resolve($contract, $due?->due_on, $paidThrough[$contract->id] ?? null, $today);

            if ($on === null || $on->toDateString() > $limit) {
                continue;
            }

            $renewals[] = ['contract' => $contract, 'on' => $on, 'due' => $due !== null && $due->due_on?->toDateString() === $on->toDateString() ? $due : null];
        }

        $dueIds = array_values(array_filter(array_map(fn (array $row): ?int => $row['due']?->id, $renewals)));
        $reminded = $dueIds === [] ? collect() : DueReminder::query()
            ->whereIn('due_id', $dueIds)
            ->groupBy('due_id')
            ->selectRaw('due_id, MAX(created_at) AS last_at')
            ->pluck('last_at', 'due_id');

        return collect($renewals)
            ->map(function (array $row) use ($reminded, $services, $paidThrough, $today): Renewal {
                /** @var Contract $contract */
                $contract = $row['contract'];
                /** @var Due|null $due */
                $due = $row['due'];
                $last = $this->lastContact($due, $reminded->get($due->id ?? 0));
                $step = RenewalLadder::currentStep($contract->cycle, $row['on'], $today);

                return new Renewal(
                    contract: $contract,
                    renewalOn: $row['on'],
                    due: $due,
                    services: $services[$contract->id] ?? [],
                    paidThrough: $paidThrough[$contract->id] ?? null,
                    lastContactAt: $last,
                    step: $step,
                    toContact: $due?->renewal_state !== RenewalState::Declined
                        && RenewalLadder::toContact($contract->cycle, $row['on'], $last, $today, $due?->renewal_state === RenewalState::Confirmed),
                );
            })
            ->sortBy(fn (Renewal $renewal): string => $renewal->renewalOn->toDateString().'-'.str_pad((string) $renewal->contract->id, 10, '0', STR_PAD_LEFT))
            ->values();
    }

    /** @return Collection<int, Renewal> */
    public function toContactToday(User $viewer, ?CarbonImmutable $today = null): Collection
    {
        return $this->upcoming($viewer, $today)->filter(fn (Renewal $renewal): bool => $renewal->toContact)->values();
    }

    /**
     * Renewals the client declined in the last twelve months, latest first.
     *
     * @return Collection<int, Due>
     */
    public function declined(User $viewer, ?CarbonImmutable $today = null): Collection
    {
        $today ??= AlgerianDate::today();

        return Due::query()
            ->visibleTo($viewer)
            ->where('renewal_state', RenewalState::Declined->value)
            ->where('renewal_state_at', '>=', $today->subYear()->startOfDay())
            ->whereHas('client')
            ->with(['client:id,name,code', 'contract:id,title,type,cycle,client_id,amount_cents'])
            ->orderByDesc('renewal_state_at')
            ->get();
    }

    /** The last time someone contacted the client about this renewal: a reminder, or a recorded answer. */
    private function lastContact(?Due $due, mixed $remindedAt): ?CarbonImmutable
    {
        $dates = array_filter([
            $remindedAt !== null ? CarbonImmutable::parse((string) $remindedAt)->setTimezone('Africa/Algiers') : null,
            $due?->renewal_state_at?->setTimezone('Africa/Algiers'),
        ]);

        if ($dates === []) {
            return null;
        }

        usort($dates, fn (CarbonImmutable $a, CarbonImmutable $b): int => $b <=> $a);

        return $dates[0];
    }

    /**
     * The services each contract currently bills.
     *
     * @param  list<int>  $contractIds
     * @return array<int, list<array{id: int, name: string}>>
     */
    private function services(array $contractIds): array
    {
        $services = [];

        $items = ContractItem::query()
            ->whereIn('contract_id', $contractIds)
            ->current()
            ->whereNotNull('service_id')
            ->with('service:id,name')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($items as $item) {
            if ($item->service !== null) {
                $services[$item->contract_id][$item->service->id] = ['id' => $item->service->id, 'name' => $item->service->name];
            }
        }

        return array_map(fn (array $list): array => array_values($list), $services);
    }
}
