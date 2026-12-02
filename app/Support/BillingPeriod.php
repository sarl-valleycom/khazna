<?php

namespace App\Support;

use App\Enums\Cycle;
use App\Models\Contract;
use Carbon\CarbonImmutable;

/**
 * The billing periods of a recurring contract. Periods start on the contract's start date
 * plus a whole number of cycles, computed exactly as GenerateDues does (a 31 Jan anchor
 * bills on 28 Feb, then 31 Mar), so a period found here is always one the dues engine
 * would generate.
 */
final class BillingPeriod
{
    /**
     * The start of the period that contains `$today`: the latest period start on or before
     * it. Null when the contract starts later, or for a one-time contract.
     */
    public static function currentStart(Contract $contract, CarbonImmutable $today): ?CarbonImmutable
    {
        $months = $contract->cycle->months();
        $anchor = $contract->starts_on->startOfDay();
        $day = $today->toDateString();

        if ($contract->cycle === Cycle::Once || $months <= 0 || $anchor->toDateString() > $day) {
            return null;
        }

        $monthOffset = ($today->year - $anchor->year) * 12 + ($today->month - $anchor->month);
        $step = intdiv(max(0, $monthOffset), $months);
        $start = CycleArithmetic::addMonths($anchor, $step * $months);

        // The month can match while the day is still ahead (anchor on the 20th, today the 5th).
        while ($step > 0 && $start->toDateString() > $day) {
            $step--;
            $start = CycleArithmetic::addMonths($anchor, $step * $months);
        }

        return $start;
    }

    /**
     * Whether `$date` is a period start of this contract's schedule, before or after its
     * start date: a subscription entered with its last renewal as start date was billed on
     * the same day in earlier years too.
     */
    public static function isPeriodStart(Contract $contract, CarbonImmutable $date): bool
    {
        $months = $contract->cycle->months();

        if ($contract->cycle === Cycle::Once || $months <= 0) {
            return false;
        }

        $anchor = $contract->starts_on->startOfDay();
        $monthOffset = ($date->year - $anchor->year) * 12 + ($date->month - $anchor->month);

        return $monthOffset % $months === 0
            && CycleArithmetic::addMonths($anchor, $monthOffset)->toDateString() === $date->toDateString();
    }

    /**
     * Period starts from `$from` up to and including the period running `$today`, oldest first.
     *
     * @return list<CarbonImmutable>
     */
    public static function startsBetween(Contract $contract, CarbonImmutable $from, CarbonImmutable $today, int $limit = 120): array
    {
        $months = $contract->cycle->months();

        if ($contract->cycle === Cycle::Once || $months <= 0 || ! self::isPeriodStart($contract, $from)) {
            return [];
        }

        $anchor = $contract->starts_on->startOfDay();
        $step = intdiv(($from->year - $anchor->year) * 12 + ($from->month - $anchor->month), $months);
        $starts = [];

        while (count($starts) < $limit) {
            $start = CycleArithmetic::addMonths($anchor, $step * $months);

            if ($start->toDateString() > $today->toDateString()) {
                break;
            }

            $starts[] = $start;
            $step++;
        }

        return $starts;
    }

    /** The last day of the period that starts on `$start`: the day before the next period starts. */
    public static function endOf(Contract $contract, CarbonImmutable $start): CarbonImmutable
    {
        $months = $contract->cycle->months();
        $anchor = $contract->starts_on->startOfDay();
        $monthOffset = ($start->year - $anchor->year) * 12 + ($start->month - $anchor->month);
        $step = intdiv($monthOffset, max(1, $months));

        return CycleArithmetic::addMonths($anchor, ($step + 1) * $months)->subDay();
    }
}
