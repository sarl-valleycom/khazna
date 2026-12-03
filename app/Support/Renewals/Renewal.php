<?php

namespace App\Support\Renewals;

use App\Enums\RenewalState;
use App\Models\Contract;
use App\Models\Due;
use Carbon\CarbonImmutable;

/**
 * A contract's next renewal as the renewals page, Today and the notifications see it.
 */
final readonly class Renewal
{
    /**
     * @param  list<array{id: int, name: string}>  $services  What the contract pays for.
     */
    public function __construct(
        public Contract $contract,
        public CarbonImmutable $renewalOn,
        public ?Due $due,
        public array $services,
        public ?CarbonImmutable $paidThrough,
        public ?CarbonImmutable $lastContactAt,
        public ?int $step,
        public bool $toContact,
    ) {}

    public function state(): ?RenewalState
    {
        return $this->due?->renewal_state;
    }

    /** What the client is asked: what is left on the due, or the contract amount before it exists. */
    public function amountCents(): int
    {
        return $this->due !== null ? $this->due->remainingCents() : $this->contract->amount_cents;
    }

    public function tab(CarbonImmutable $today): string
    {
        return match (true) {
            $this->renewalOn->toDateString() < $today->toDateString() => 'overdue',
            $this->renewalOn->toDateString() <= $today->endOfMonth()->toDateString() => 'this_month',
            $this->renewalOn->toDateString() <= $today->startOfMonth()->addMonthNoOverflow()->endOfMonth()->toDateString() => 'next_month',
            default => 'later',
        };
    }
}
