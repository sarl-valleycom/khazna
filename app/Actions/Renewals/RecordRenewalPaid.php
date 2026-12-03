<?php

namespace App\Actions\Renewals;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Enums\NotificationType;
use App\Enums\ServiceStatus;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Service;
use App\Models\User;
use App\Support\Notifications\Notifier;
use App\Support\PaidThrough;

/**
 * A renewal due was paid in full (architecture 6): each service the contract pays for gets
 * `renewal.paid` with the new paid-through date. A service suspended meanwhile is proposed
 * for resuming to the owner (SUS-02); resuming stays a person's decision.
 */
class RecordRenewalPaid
{
    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly Notifier $notifier,
    ) {}

    /** Call in the payment's transaction, after the due was recalculated. */
    public function handle(Due $due, ?User $actor): void
    {
        $due->loadMissing('contract');
        $contract = $due->contract;

        if ($due->status !== DueStatus::Paid
            || $contract === null
            || $contract->client_id === null
            || $contract->type !== ContractType::SaasRenewal
            || $contract->cycle === Cycle::Once) {
            return;
        }

        $paidThrough = PaidThrough::forContract($contract);

        $services = Service::query()
            ->whereIn('id', ContractItem::query()->where('contract_id', $contract->id)->current()->whereNotNull('service_id')->select('service_id'))
            ->where('client_id', $contract->client_id)
            ->live()
            ->orderBy('id')
            ->get();

        foreach ($services as $service) {
            $this->timeline->record(ClientEventType::RenewalPaid, $contract->client_id, $due, array_filter([
                'name' => $service->name,
                'paid_through' => $paidThrough?->toDateString(),
                'due_on' => $due->due_on?->toDateString(),
            ], fn (mixed $value): bool => $value !== null), serviceId: $service->id, actor: $actor);

            if ($service->status === ServiceStatus::Suspended) {
                $this->notifier->send(
                    $this->notifier->owners(),
                    NotificationType::ServiceResume,
                    'resume:service:'.$service->id.':due:'.$due->id,
                    route('services.show', $service, false),
                    __(':service was paid for', ['service' => $service->name]),
                    __('It is suspended. Resume it if the client is back in good standing.'),
                    action: __('Resume service'),
                );
            }
        }
    }
}
