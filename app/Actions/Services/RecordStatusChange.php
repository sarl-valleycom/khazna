<?php

namespace App\Actions\Services;

use App\Enums\ServiceEndReason;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\ServiceStatusChange;
use App\Models\User;
use Carbon\CarbonImmutable;

/** One row of a service's status history, written with the change it records. */
class RecordStatusChange
{
    public function handle(
        Service $service,
        ?ServiceStatus $from,
        ServiceStatus $to,
        CarbonImmutable $effectiveOn,
        ?User $actor,
        ?string $reason = null,
        ?ServiceEndReason $endReason = null,
    ): ServiceStatusChange {
        return ServiceStatusChange::query()->create([
            'service_id' => $service->id,
            'from_status' => $from,
            'to_status' => $to,
            'end_reason' => $endReason,
            'reason' => $reason,
            'effective_on' => $effectiveOn->toDateString(),
            'changed_by' => $actor?->id,
        ]);
    }
}
