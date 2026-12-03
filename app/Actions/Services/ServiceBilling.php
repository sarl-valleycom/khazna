<?php

namespace App\Actions\Services;

use App\Enums\Cycle;

/** How a new service is paid (SVC-04): not billed, a line on a contract the client has, or a new contract. */
final readonly class ServiceBilling
{
    private function __construct(
        public string $mode,
        public ?int $contractId = null,
        public int $quantity = 1,
        public ?int $unitAmountCents = null,
        public ?Cycle $cycle = null,
        public ?string $startsOn = null,
        public bool $autoRenew = true,
    ) {}

    public static function none(): self
    {
        return new self('none');
    }

    public static function existing(int $contractId, int $quantity, int $unitAmountCents): self
    {
        return new self('existing', contractId: $contractId, quantity: $quantity, unitAmountCents: $unitAmountCents);
    }

    public static function newContract(Cycle $cycle, string $startsOn, int $quantity, int $unitAmountCents, bool $autoRenew = true): self
    {
        return new self('new', quantity: $quantity, unitAmountCents: $unitAmountCents, cycle: $cycle, startsOn: $startsOn, autoRenew: $autoRenew);
    }

    public function isBilled(): bool
    {
        return $this->mode !== 'none';
    }
}
