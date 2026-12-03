<?php

namespace App\Data;

use App\Models\Due;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A renewal the client declined, on the renewals page. Needs client and contract loaded. */
#[TypeScript]
class DeclinedRenewalData extends Data
{
    public function __construct(
        public int $dueId,
        public int $clientId,
        public string $clientName,
        public ?int $contractId,
        public ?string $contractName,
        public ?string $renewalOn,
        public int $amountCents,
        public ?string $reasonLabel,
        public ?string $detail,
        public ?string $declinedAt,
    ) {}

    public static function fromDue(Due $due): self
    {
        return new self(
            dueId: $due->id,
            clientId: (int) $due->client_id,
            clientName: $due->client->name ?? '',
            contractId: $due->contract_id,
            contractName: $due->contract?->displayName(),
            renewalOn: $due->due_on?->toDateString(),
            amountCents: $due->amount_due_cents,
            reasonLabel: $due->renewal_decline_reason?->label(),
            detail: $due->canceled_reason,
            declinedAt: $due->renewal_state_at?->toIso8601String(),
        );
    }
}
