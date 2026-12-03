<?php

namespace App\Data;

use App\Models\ContractItem;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A current line of a contract, for its page and its form. Only sent to people who see amounts. */
#[TypeScript]
class ContractLineData extends Data
{
    public function __construct(
        public int $id,
        public ?int $serviceId,
        public ?string $serviceName,
        public ?string $serviceReference,
        public string $description,
        public int $quantity,
        public int $unitAmountCents,
        public int $amountCents,
    ) {}

    public static function fromItem(ContractItem $item): self
    {
        return new self(
            id: $item->id,
            serviceId: $item->service_id,
            serviceName: $item->service?->name,
            serviceReference: $item->service?->reference,
            description: $item->description,
            quantity: $item->quantity,
            unitAmountCents: $item->unit_amount_cents,
            amountCents: $item->amount_cents,
        );
    }
}
