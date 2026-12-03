<?php

namespace App\Data;

use App\Enums\ManagedBy;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A service's page header and overview. No amounts: the billing panel is separate. */
#[TypeScript]
class ServiceShowData extends Data
{
    /**
     * @param  array<string, mixed>  $details  The stored details, for the edit form.
     * @param  list<array{label: string, value: string, type: string}>  $detailsDisplay
     * @param  array{id: int, name: string, reference: string}|null  $replacedBy
     * @param  array{id: int, name: string, reference: string}|null  $replaces
     * @param  array{update: bool, annotate: bool, upload: bool, classify: bool}  $abilities
     */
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
        public ?string $identifierLabel,
        public int $clientId,
        public string $clientName,
        public ?string $clientCode,
        public int $serviceTypeId,
        public string $typeName,
        public ?int $assignedTo,
        public ?string $assigneeName,
        public ManagedBy $managedBy,
        public string $managedByLabel,
        public ?int $supplierId,
        public ?string $supplierName,
        public ?string $orderedOn,
        public ?string $startedOn,
        public ?string $activatedOn,
        public ?string $suspendedOn,
        public ?string $endedOn,
        public ?string $endReasonLabel,
        public ?string $warrantyUntil,
        public bool $underWarranty,
        public bool $isLegacy,
        public array $details,
        public array $detailsDisplay,
        public ?string $description,
        public ?array $replacedBy,
        public ?array $replaces,
        public ?string $paidThrough,
        public array $abilities,
    ) {}

    /** Needs client, type, assignee, supplier and replacedBy loaded. */
    public static function fromService(Service $service, User $viewer, ?CarbonImmutable $paidThrough, ?Service $replaces, CarbonImmutable $today): self
    {
        $ref = fn (?Service $other): ?array => $other === null ? null : ['id' => $other->id, 'name' => $other->name, 'reference' => (string) $other->reference];

        return new self(
            id: $service->id,
            reference: (string) $service->reference,
            name: $service->name,
            kind: $service->kind,
            kindLabel: $service->kind->label(),
            status: $service->status,
            statusLabel: $service->status->label(),
            hostname: $service->hostname,
            identifier: $service->identifier,
            identifierLabel: $service->kind->identifierLabel(),
            clientId: $service->client_id,
            clientName: $service->client->name ?? '',
            clientCode: $service->client?->code,
            serviceTypeId: $service->service_type_id,
            typeName: $service->serviceType->name ?? '',
            assignedTo: $service->assigned_to,
            assigneeName: $service->assignee?->name,
            managedBy: $service->managed_by,
            managedByLabel: $service->managed_by->label(),
            supplierId: $service->supplier_id,
            supplierName: $service->supplier?->name,
            orderedOn: $service->ordered_on?->toDateString(),
            startedOn: $service->started_on?->toDateString(),
            activatedOn: $service->activated_on?->toDateString(),
            suspendedOn: $service->suspended_on?->toDateString(),
            endedOn: $service->ended_on?->toDateString(),
            endReasonLabel: $service->end_reason?->label(),
            warrantyUntil: $service->warranty_until?->toDateString(),
            underWarranty: $service->warranty_until !== null && $service->warranty_until->toDateString() >= $today->toDateString(),
            isLegacy: $service->is_legacy,
            details: $service->details ?? [],
            detailsDisplay: self::display($service),
            description: $service->description,
            replacedBy: $ref($service->replacedBy),
            replaces: $ref($replaces),
            paidThrough: $paidThrough?->toDateString(),
            abilities: [
                'update' => $viewer->can('update', $service),
                'annotate' => $viewer->can('annotate', $service->client),
                'upload' => $viewer->can('update', $service) || $viewer->can('update', $service->client),
                'classify' => $viewer->can('classify', Service::class),
            ],
        );
    }

    /**
     * The details as label and readable value, in the form's order; empty fields left out.
     *
     * @return list<array{label: string, value: string, type: string}>
     */
    private static function display(Service $service): array
    {
        $stored = $service->details ?? [];
        $rows = [];

        foreach ($service->kind->detailsClass()::fields() as $field) {
            $value = $stored[$field['key']] ?? null;

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            if ($field['type'] === 'pairs' && is_array($value)) {
                foreach ($value as $entry) {
                    if (is_array($entry) && isset($entry['key'])) {
                        $rows[] = ['label' => (string) $entry['key'], 'value' => (string) ($entry['value'] ?? ''), 'type' => 'text'];
                    }
                }

                continue;
            }

            $text = match ($field['type']) {
                'boolean' => $value ? 'Yes' : 'No',
                'select' => collect($field['options'] ?? [])->firstWhere('value', $value)['label'] ?? (string) $value,
                'list' => implode(', ', array_map('strval', (array) $value)),
                'service' => Service::query()->whereKey((int) $value)->value('name') ?? '',
                default => is_scalar($value) ? (string) $value : '',
            };

            $rows[] = ['label' => $field['label'], 'value' => $text, 'type' => $field['type']];
        }

        return $rows;
    }
}
