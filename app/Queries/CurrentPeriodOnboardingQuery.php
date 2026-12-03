<?php

namespace App\Queries;

use App\Data\CurrentPeriodRowData;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Models\Contract;
use App\Models\Due;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\BillingPeriod;
use Carbon\CarbonImmutable;

/**
 * Active recurring contracts whose period running today has no due: subscriptions entered
 * into Khazna after their current period had already started. The dues engine only looks
 * forward, so without a decision here that period would simply be missing from the history.
 */
class CurrentPeriodOnboardingQuery
{
    /**
     * @return list<CurrentPeriodRowData>
     */
    public function handle(User $actor, ?CarbonImmutable $today = null): array
    {
        $today = $today?->startOfDay() ?? AlgerianDate::today();

        $contracts = Contract::query()
            ->visibleTo($actor)
            ->withParties()
            ->where('status', ContractStatus::Active)
            ->where('type', '!=', ContractType::CustomProject->value)
            ->where('cycle', '!=', Cycle::Once->value)
            ->where(fn ($query) => $query->whereHas('client')->orWhereHas('supplier'))
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        $periods = [];

        foreach ($contracts as $contract) {
            $start = BillingPeriod::currentStart($contract, $today);

            if ($start !== null && ($contract->ends_on === null || $contract->ends_on->toDateString() >= $start->toDateString())) {
                $periods[$contract->id] = $start;
            }
        }

        if ($periods === []) {
            return [];
        }

        // Any due on that period counts, canceled ones too: someone has already decided about it.
        $recorded = Due::query()
            ->whereIn('contract_id', array_keys($periods))
            ->get(['contract_id', 'period'])
            ->map(fn (Due $due): string => $due->contract_id.'|'.$due->period?->toDateString())
            ->flip();

        return array_values($contracts
            ->filter(fn (Contract $contract): bool => isset($periods[$contract->id])
                && ! $recorded->has($contract->id.'|'.$periods[$contract->id]->toDateString()))
            ->map(fn (Contract $contract): CurrentPeriodRowData => CurrentPeriodRowData::fromContract(
                $contract,
                $periods[$contract->id],
                BillingPeriod::endOf($contract, $periods[$contract->id]),
            ))
            ->all());
    }
}
