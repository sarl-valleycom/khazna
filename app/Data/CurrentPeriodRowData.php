<?php

namespace App\Data;

use App\Enums\Direction;
use App\Models\Contract;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One contract on the "Periods before Khazna" screen. */
#[TypeScript]
class CurrentPeriodRowData extends Data
{
    public function __construct(
        public int $contractId,
        public string $partyName,
        public string $typeLabel,
        public Direction $direction,
        public int $amountCents,
        public string $amountFormatted,
        public string $cycleLabel,
        public string $periodStart,
        public string $periodEnd,
    ) {}

    /** Needs the contract's parties loaded (withParties). */
    public static function fromContract(Contract $contract, CarbonImmutable $start, CarbonImmutable $end): self
    {
        return new self(
            contractId: $contract->id,
            partyName: $contract->partyName(),
            typeLabel: $contract->type->label(),
            direction: $contract->direction,
            amountCents: $contract->amount_cents,
            amountFormatted: Money::fromCents($contract->amount_cents)->format(),
            cycleLabel: $contract->cycle->label(),
            periodStart: $start->toDateString(),
            periodEnd: $end->toDateString(),
        );
    }
}
