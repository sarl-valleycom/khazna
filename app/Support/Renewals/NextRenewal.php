<?php

namespace App\Support\Renewals;

use App\Actions\Dues\GenerateDues;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Models\Contract;
use App\Models\Due;
use App\Support\AlgerianDate;
use App\Support\PaidThrough;
use Carbon\CarbonImmutable;

/**
 * The next renewal of a recurring contract (REN-01): its earliest open due when one is owed,
 * otherwise the start of the period after the paid-through date, on the contract's schedule.
 * Independent of the dues generation window: dues exist 30 days ahead, renewals show 90 days
 * ahead, and a renewal acted on early gets its due then (GenerateDues::ensurePeriod).
 */
final class NextRenewal
{
    public function __construct(private readonly GenerateDues $dues) {}

    /** Only running subscriptions of a client renew: not projects, costs or paused contracts. */
    public static function renews(Contract $contract): bool
    {
        return $contract->client_id !== null
            && $contract->status === ContractStatus::Active
            && $contract->cycle !== Cycle::Once
            && $contract->type !== ContractType::CustomProject
            && $contract->type !== ContractType::RecurringCost;
    }

    public function forContract(Contract $contract, ?CarbonImmutable $today = null): ?CarbonImmutable
    {
        $today ??= AlgerianDate::today();

        if (! self::renews($contract)) {
            return null;
        }

        $open = Due::query()
            ->where('contract_id', $contract->id)
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->whereNotNull('due_on')
            ->orderBy('due_on')
            ->value('due_on');

        return $this->resolve($contract, $open !== null ? CarbonImmutable::parse((string) $open, 'Africa/Algiers') : null, PaidThrough::forContract($contract), $today);
    }

    /**
     * The same rule, from facts the caller already loaded for many contracts at once.
     */
    public function resolve(Contract $contract, ?CarbonImmutable $earliestOpenDue, ?CarbonImmutable $paidThrough, CarbonImmutable $today): ?CarbonImmutable
    {
        if (! self::renews($contract)) {
            return null;
        }

        if ($earliestOpenDue !== null) {
            return $earliestOpenDue->startOfDay();
        }

        // The period after the paid one, if the contract still bills then; else the next date it bills.
        $after = $paidThrough?->addDay()->startOfDay();
        $from = $after !== null && $after->toDateString() >= $today->toDateString() ? $after : $today;

        return $this->dues->nextScheduledDate($contract, $from);
    }
}
