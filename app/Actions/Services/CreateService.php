<?php

namespace App\Actions\Services;

use App\Actions\Clients\RefreshClientLifecycle;
use App\Actions\Contracts\CreateContract;
use App\Actions\Contracts\SaveContractLines;
use App\Actions\Timeline\TimelineWriter;
use App\Data\ContractInput;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\ManagedBy;
use App\Enums\ServiceStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a service to a client from a catalog entry, and, in the same transaction, what pays
 * for it: a line on one of the client's contracts, a new contract, or nothing. The events
 * (service.ordered, then contract.created or contract.amended) share one batch.
 */
class CreateService
{
    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly RecordStatusChange $history,
        private readonly CreateContract $createContract,
        private readonly SaveContractLines $lines,
        private readonly RefreshClientLifecycle $lifecycle,
        private readonly ProvisionService $provision,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  From ServiceAttributes.
     * @param  string|null  $since  The go-live date of a service that is already live, or the start of work.
     * @param  array<string, mixed>  $eventPayload  Extra facts for the service.ordered event.
     * @param  array<string, string|null>  $deadlineDates  The provider dates asked when it is live (DL-01).
     */
    public function handle(
        User $actor,
        Client $client,
        ServiceType $type,
        array $attributes,
        ServiceStatus $status = ServiceStatus::Pending,
        ?string $since = null,
        ?ServiceBilling $billing = null,
        array $eventPayload = [],
        array $deadlineDates = [],
    ): Service {
        $billing ??= ServiceBilling::none();
        $today = AlgerianDate::today();
        $since = $since !== null ? CarbonImmutable::parse($since, 'Africa/Algiers')->startOfDay() : $today;

        if (! in_array($status, [ServiceStatus::Pending, ServiceStatus::InProgress, ServiceStatus::Active], true)) {
            throw ValidationException::withMessages(['status' => __('A new service is not started, in progress or already live.')]);
        }

        if ($since->gt($today)) {
            throw ValidationException::withMessages(['since' => __('This date cannot be in the future.')]);
        }

        return DB::transaction(function () use ($actor, $client, $type, $attributes, $status, $since, $billing, $eventPayload, $deadlineDates): Service {
            $name = trim((string) ($attributes['name'] ?? ''));

            $service = Service::query()->create([
                'managed_by' => ManagedBy::Us,
                'supplier_id' => $type->default_supplier_id,
                ...$attributes,
                'name' => $name !== '' ? $name : $type->kind->suggestedName($attributes['hostname'] ?? null, $type->name),
                'client_id' => $client->id,
                'service_type_id' => $type->id,
                'kind' => $type->kind,
                'status' => $status,
                'ordered_on' => $since->toDateString(),
                'started_on' => $status === ServiceStatus::InProgress ? $since->toDateString() : null,
                'activated_on' => $status === ServiceStatus::Active ? $since->toDateString() : null,
                'warranty_until' => $attributes['warranty_until'] ?? ($status === ServiceStatus::Active && $type->warranty_months
                    ? $since->addMonthsNoOverflow($type->warranty_months)->toDateString()
                    : null),
            ]);

            $this->history->handle($service, null, $status, $since, $actor);

            [$occurredAt, $precision] = TimelineWriter::fromDate($since);
            $this->timeline->record(ClientEventType::ServiceOrdered, $client, $service, [
                'name' => $service->name,
                'kind' => $service->kind->value,
                'type' => $type->name,
                'status' => $status->value,
                ...$eventPayload,
            ], occurredAt: $occurredAt, precision: $precision, serviceId: $service->id, actor: $actor);

            $this->bill($actor, $client, $service, $billing);

            if ($status === ServiceStatus::Active) {
                $this->provision->handle($service, $deadlineDates);
            }

            $this->lifecycle->handle($client->id);

            return $service;
        });
    }

    private function bill(User $actor, Client $client, Service $service, ServiceBilling $billing): void
    {
        if ($billing->mode === 'existing') {
            $contract = Contract::query()
                ->whereKey($billing->contractId)
                ->where('client_id', $client->id)
                ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])
                ->lockForUpdate()
                ->first();

            if ($contract === null) {
                throw ValidationException::withMessages(['billing.contract_id' => __('Choose a running contract of this client.')]);
            }

            if ($contract->type === ContractType::CustomProject) {
                throw ValidationException::withMessages(['billing.contract_id' => __('A project\'s amount is fixed by its milestones: add the service to a subscription, or bill it separately.')]);
            }

            $lines = array_values($contract->items()->current()->get()
                ->map(fn (ContractItem $item): array => ['id' => $item->id, 'service_id' => $item->service_id, 'description' => $item->description, 'quantity' => $item->quantity, 'unit_amount_cents' => $item->unit_amount_cents])
                ->all());
            $lines[] = ['id' => null, 'service_id' => $service->id, 'description' => $service->name, 'quantity' => $billing->quantity, 'unit_amount_cents' => (int) $billing->unitAmountCents];

            $amended = $this->lines->handle($contract, $lines, $actor);

            if ($amended !== null) {
                $this->timeline->record(ClientEventType::ContractAmended, $client, $contract, [
                    'changes' => ['amount_cents' => $amended['amount']],
                    'lines' => $amended['lines'],
                ], serviceId: $service->id, actor: $actor);
            }

            return;
        }

        if ($billing->mode === 'new') {
            $this->createContract->handle($actor, new ContractInput(
                type: ContractType::SaasRenewal,
                clientId: $client->id,
                supplierId: null,
                categoryId: null,
                amountCents: $billing->quantity * (int) $billing->unitAmountCents,
                cycle: ($billing->cycle ?? throw ValidationException::withMessages(['billing.cycle' => __('Choose how often it is billed.')]))->value,
                startsOn: (string) $billing->startsOn,
                endsOn: null,
                autoRenew: $billing->autoRenew,
                notes: null,
                attachment: null,
                lines: [['service_id' => $service->id, 'description' => $service->name, 'quantity' => $billing->quantity, 'unit_amount_cents' => (int) $billing->unitAmountCents]],
                title: $service->name,
            ));
        }
    }
}
