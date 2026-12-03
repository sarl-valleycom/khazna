<?php

use App\Enums\Cycle;
use App\Models\Contract;
use App\Support\BillingPeriod;
use Carbon\CarbonImmutable;

function periodContract(string $startsOn, Cycle $cycle): Contract
{
    return new Contract(['starts_on' => $startsOn, 'cycle' => $cycle]);
}

/** @return array{0: string|null, 1: string|null} */
function currentPeriod(string $startsOn, Cycle $cycle, string $today): array
{
    $contract = periodContract($startsOn, $cycle);
    $start = BillingPeriod::currentStart($contract, CarbonImmutable::parse($today, 'Africa/Algiers'));

    return [$start?->toDateString(), $start === null ? null : BillingPeriod::endOf($contract, $start)->toDateString()];
}

test('the current period is the latest period start on or before today, with hand-computed dates', function (string $startsOn, Cycle $cycle, string $today, ?string $start, ?string $end) {
    expect(currentPeriod($startsOn, $cycle, $today))->toBe([$start, $end]);
})->with([
    // A subscription entered on 2 Dec 2026 with its last renewal on 2 Jan 2026.
    'yearly, renewed in January' => ['2026-01-02', Cycle::Yearly, '2026-12-02', '2026-01-02', '2027-01-01'],
    // Renewed yesterday: the new period has begun.
    'yearly, renewed yesterday' => ['2025-12-01', Cycle::Yearly, '2026-12-02', '2026-12-01', '2027-11-30'],
    'yearly, renews today' => ['2025-12-02', Cycle::Yearly, '2026-12-02', '2026-12-02', '2027-12-01'],
    // 31 Jan monthly bills on 28 Feb (no overflow), then 31 Mar.
    'monthly on the 31st, the day before February\'s date' => ['2026-01-31', Cycle::Monthly, '2026-02-27', '2026-01-31', '2026-02-27'],
    'monthly on the 31st, on February\'s date' => ['2026-01-31', Cycle::Monthly, '2026-02-28', '2026-02-28', '2026-03-30'],
    // Same month as a period start but before its day: the previous period is still running.
    'quarterly, day not reached yet' => ['2026-03-20', Cycle::Quarterly, '2026-09-05', '2026-06-20', '2026-09-19'],
    // 29 Feb yearly falls on 28 Feb in common years.
    'yearly from a leap day' => ['2024-02-29', Cycle::Yearly, '2026-03-01', '2026-02-28', '2027-02-27'],
    'starts in the future' => ['2027-01-10', Cycle::Yearly, '2026-12-02', null, null],
    'starts today' => ['2026-12-02', Cycle::Monthly, '2026-12-02', '2026-12-02', '2027-01-01'],
    'one-time contract' => ['2026-05-01', Cycle::Once, '2026-12-02', null, null],
]);
