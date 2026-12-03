<?php

namespace App\Data;

use App\Enums\DeadlineKind;
use App\Enums\DeadlineRecurs;
use App\Enums\DeadlineSource;
use App\Enums\DeadlineStatus;
use App\Models\ServiceDeadline;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A technical deadline in a list (DL-02). No amounts: everyone who sees services sees it.
 * Needs service (with client), assignee and handler loaded.
 */
#[TypeScript]
class ServiceDeadlineData extends Data
{
    public function __construct(
        public int $id,
        public int $serviceId,
        public string $serviceName,
        public string $serviceKindLabel,
        public int $clientId,
        public string $clientName,
        public DeadlineKind $kind,
        public string $kindLabel,
        public string $label,
        public string $dueOn,
        public int $daysLeft,
        public DeadlineStatus $status,
        public string $statusLabel,
        public DeadlineRecurs $recurs,
        public DeadlineSource $source,
        public ?int $assignedTo,
        public ?string $responsibleName,
        public ?string $handledOn,
        public ?string $handledNote,
        public ?string $handlerName,
        public string $handledPhrase,
        /** A date the registry gives that differs from this one, to confirm (MON-02 rdap). */
        public ?string $proposedOn,
        public bool $canManage,
    ) {}

    /** @param array<int, string> $responsibleNames User id => name. */
    public static function fromDeadline(ServiceDeadline $deadline, CarbonImmutable $today, bool $canManage, array $responsibleNames = [], ?string $proposedOn = null): self
    {
        $service = $deadline->service;
        $responsible = $deadline->responsibleId();

        return new self(
            id: $deadline->id,
            serviceId: $deadline->service_id,
            serviceName: $service->name ?? '',
            serviceKindLabel: $service?->kind->label() ?? '',
            clientId: (int) $service?->client_id,
            clientName: $service?->client->name ?? '',
            kind: $deadline->kind,
            kindLabel: $deadline->kind->label(),
            label: $deadline->label,
            dueOn: $deadline->due_on->toDateString(),
            daysLeft: AlgerianDate::daysBetween($today, $deadline->due_on),
            status: $deadline->status,
            statusLabel: $deadline->status->label(),
            recurs: $deadline->recurs,
            source: $deadline->source,
            assignedTo: $deadline->assigned_to,
            responsibleName: $responsible !== null ? ($responsibleNames[$responsible] ?? null) : null,
            handledOn: $deadline->handled_on?->toDateString(),
            handledNote: $deadline->handled_note,
            handlerName: $deadline->handler?->name,
            handledPhrase: $deadline->kind->handledPhrase(),
            proposedOn: $proposedOn !== null && $proposedOn !== $deadline->due_on->toDateString() ? $proposedOn : null,
            canManage: $canManage && $deadline->status->isPending(),
        );
    }
}
