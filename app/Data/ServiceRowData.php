<?php

namespace App\Data;

use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A service in a list. No amounts: every role that sees services sees this. Needs client, assignee and supplier loaded. */
#[TypeScript]
class ServiceRowData extends Data
{
    public function __construct(
        public int $id,
        public string $reference,
        public string $name,
        public ServiceKind $kind,
        public string $kindLabel,
        public ServiceStatus $status,
        public string $statusLabel,
        public ?string $hostname,
        public ?string $identifier,
        public int $clientId,
        public string $clientName,
        public ?string $assigneeName,
        public string $managedByLabel,
        public ?string $supplierName,
        public bool $isLegacy,
        public ?string $activatedOn,
        public ?string $endedOn,
        public ?string $endReasonLabel,
        public ?string $paidThrough,
    ) {}

    public static function fromService(Service $service, ?CarbonImmutable $paidThrough = null): self
    {
        return new self(
            id: $service->id,
            reference: $service->reference ?? Service::referenceFor($service->id),
            name: $service->name,
            kind: $service->kind,
            kindLabel: $service->kind->label(),
            status: $service->status,
            statusLabel: $service->status->label(),
            hostname: $service->hostname,
            identifier: $service->identifier,
            clientId: $service->client_id,
            clientName: $service->client->name ?? '',
            assigneeName: $service->assignee?->name,
            managedByLabel: $service->managed_by->label(),
            supplierName: $service->supplier?->name,
            isLegacy: $service->is_legacy,
            activatedOn: $service->activated_on?->toDateString(),
            endedOn: $service->ended_on?->toDateString(),
            endReasonLabel: $service->end_reason?->label(),
            paidThrough: $paidThrough?->toDateString(),
        );
    }
}
