<?php

namespace App\Support\Today;

use App\Enums\MonitorStatus;
use App\Models\Monitor;
use App\Support\Monitors\Probe;
use Illuminate\Database\Eloquent\Builder;

/** Monitors that are not up, on live services (Today, the monitors page, the sidebar). */
final class MonitorRows
{
    /** @return Builder<Monitor> */
    public static function failing(): Builder
    {
        return Monitor::query()
            ->active()
            ->whereIn('status', [MonitorStatus::Down->value, MonitorStatus::Warning->value]);
    }

    /** @return array{id: int, serviceId: int, serviceName: string, clientId: int, clientName: string, kindLabel: string, status: string, statusLabel: string, detail: string|null, since: string|null, target: string, enabled: bool} */
    public static function row(Monitor $monitor): array
    {
        $detail = $monitor->last_value['detail'] ?? null;

        return [
            'id' => $monitor->id,
            'serviceId' => $monitor->service_id,
            'serviceName' => $monitor->service->name ?? '',
            'clientId' => (int) $monitor->service?->client_id,
            'clientName' => $monitor->service?->client->name ?? '',
            'kindLabel' => $monitor->kind->label(),
            'status' => $monitor->status->value,
            'statusLabel' => $monitor->status->label(),
            'detail' => is_string($detail) ? Probe::readable($detail) : null,
            'since' => $monitor->last_changed_at?->toIso8601String(),
            'target' => $monitor->target,
            'enabled' => $monitor->enabled,
        ];
    }
}
