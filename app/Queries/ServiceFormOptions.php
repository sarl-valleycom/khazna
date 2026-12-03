<?php

namespace App\Queries;

use App\Data\ServiceKindData;
use App\Data\ServiceTypeOptionData;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\ManagedBy;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;

/** The choices the service form needs, for one client and viewer. */
class ServiceFormOptions
{
    /**
     * @param  ServiceType|null  $keep  A type to list even if deactivated (the one a service already has).
     * @return array<string, mixed>
     */
    public function handle(User $viewer, Client $client, ?ServiceType $keep = null): array
    {
        $types = ServiceType::query()
            ->where(fn ($query) => $query->where('active', true)->when($keep !== null, fn ($query) => $query->orWhere('id', $keep?->id)))
            ->ordered()
            ->get();

        $billing = $viewer->can('view-billing');

        return [
            'kinds' => ServiceKindData::forAll(),
            'types' => $types->map(fn (ServiceType $type): ServiceTypeOptionData => ServiceTypeOptionData::fromType($type, $billing))->values()->all(),
            'statuses' => array_map(fn (ServiceStatus $status): array => ['value' => $status->value, 'label' => $status->label()], [ServiceStatus::Pending, ServiceStatus::InProgress, ServiceStatus::Active]),
            'managedBy' => array_map(fn (ManagedBy $owner): array => ['value' => $owner->value, 'label' => $owner->label()], ManagedBy::cases()),
            'cycles' => array_map(fn (Cycle $cycle): array => ['value' => $cycle->value, 'label' => $cycle->label()], [Cycle::Monthly, Cycle::Quarterly, Cycle::Yearly]),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name'])->map(fn (Supplier $supplier): array => ['id' => $supplier->id, 'name' => $supplier->name])->all(),
            'hostingServices' => Service::query()->where('client_id', $client->id)->where('kind', ServiceKind::Hosting->value)->orderBy('name')->get(['id', 'name', 'reference'])
                ->map(fn (Service $service): array => ['id' => $service->id, 'name' => $service->name])->all(),
            // Billing choices only for people who see money and may change this client's contracts.
            'contracts' => $billing ? $this->contracts($viewer, $client) : [],
            'canCreateContract' => $billing && $viewer->can('create', Contract::class),
        ];
    }

    /** @return list<array{id: int, name: string, cycleLabel: string, amountFormatted: string}> */
    private function contracts(User $viewer, Client $client): array
    {
        return array_values(Contract::query()
            ->where('client_id', $client->id)
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])
            ->where('type', '!=', ContractType::CustomProject->value)
            ->with('client:id,name')
            ->orderByDesc('starts_on')
            ->get()
            ->filter(fn (Contract $contract): bool => $viewer->can('update', $contract))
            ->map(fn (Contract $contract): array => [
                'id' => $contract->id,
                'name' => $contract->displayName().' · from '.$contract->starts_on->format('d M Y'),
                'cycleLabel' => $contract->cycle->label(),
                'amountFormatted' => Money::fromCents($contract->amount_cents)->format(),
            ])
            ->values()
            ->all());
    }
}
