<?php

namespace App\Data;

use App\Enums\Direction;
use App\Models\Contract;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class AttentionContractData extends Data
{
    public function __construct(
        public int $id,
        public ?int $clientId,
        public string $clientName,
        public int $amountCents,
        public Direction $direction,
        public string $cycleLabel,
        public string $startsOn,
        public ?string $endsOn,
        public string $reason,
    ) {}

    public static function fromContract(Contract $contract, string $reason): self
    {
        return new self(
            id: $contract->id,
            clientId: $contract->client_id,
            clientName: $contract->partyName(),
            amountCents: $contract->amount_cents,
            direction: $contract->direction,
            cycleLabel: $contract->cycle->label(),
            startsOn: $contract->starts_on->toDateString(),
            endsOn: $contract->ends_on?->toDateString(),
            reason: $reason,
        );
    }
}
