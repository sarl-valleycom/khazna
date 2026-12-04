<?php

namespace App\Data;

use App\Actions\Renewals\DeclineRenewal;
use App\Enums\Capability;
use App\Enums\RenewalState;
use App\Models\User;
use App\Support\Renewals\Renewal;
use App\Support\Renewals\RenewalLadder;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A renewal on the renewals page and on Today (REN-02). Only for people who see billing. */
#[TypeScript]
class RenewalRowData extends Data
{
    /**
     * @param  list<array{id: int, name: string}>  $services
     */
    public function __construct(
        public int $contractId,
        public string $contractName,
        public string $cycleLabel,
        public int $clientId,
        public string $clientName,
        public array $services,
        public int $amountCents,
        public string $renewalOn,
        public string $timingLabel,
        public string $tab,
        public ?RenewalState $state,
        public ?string $stateLabel,
        public ?string $lastContactAt,
        public ?int $step,
        public ?string $stepLabel,
        public bool $toContact,
        public ?string $paidThrough,
        public bool $canDecline,
        public string $declineEndsOn,
        public bool $canEndServices,
    ) {}

    public static function fromRenewal(Renewal $renewal, User $viewer, CarbonImmutable $today): self
    {
        $contract = $renewal->contract;
        $state = $renewal->state();

        return new self(
            contractId: $contract->id,
            contractName: $contract->displayName(),
            cycleLabel: $contract->cycle->label(),
            clientId: (int) $contract->client_id,
            clientName: $contract->client->name ?? '',
            services: $renewal->services,
            amountCents: $renewal->amountCents(),
            renewalOn: $renewal->renewalOn->toDateString(),
            timingLabel: $renewal->timingLabel($today),
            tab: $renewal->tab($today),
            state: $state,
            stateLabel: $state?->label(),
            lastContactAt: $renewal->lastContactAt?->toIso8601String(),
            step: $renewal->step,
            stepLabel: $renewal->step !== null ? RenewalLadder::noticeLabel($renewal->step) : null,
            toContact: $renewal->toContact,
            paidThrough: $renewal->paidThrough?->toDateString(),
            // Declining cancels the due, which the server refuses once money is on it.
            canDecline: $viewer->can('changeStatus', $contract) && ! $renewal->hasPayments(),
            declineEndsOn: DeclineRenewal::endsOn($renewal->paidThrough, $renewal->renewalOn->toDateString(), $today)->toDateString(),
            canEndServices: $viewer->hasCapability(Capability::ServicesManage),
        );
    }
}
