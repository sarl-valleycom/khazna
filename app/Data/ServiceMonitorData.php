<?php

namespace App\Data;

use App\Enums\MonitorKind;
use App\Enums\MonitorStatus;
use App\Models\Monitor;
use App\Support\Monitors\Probe;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A monitor on its service's page (MON-05): where it stands, the last 7 days, 30-day uptime. */
#[TypeScript]
class ServiceMonitorData extends Data
{
    /**
     * @param  list<string>|null  $expected
     * @param  list<array{date: string, up: int, total: int}>  $days  Oldest first.
     */
    public function __construct(
        public int $id,
        public MonitorKind $kind,
        public string $kindLabel,
        public string $target,
        public ?array $expected,
        public int $intervalMinutes,
        public bool $enabled,
        public MonitorStatus $status,
        public string $statusLabel,
        public ?string $detail,
        public ?string $lastCheckedAt,
        public ?string $lastChangedAt,
        public array $days,
        public ?float $uptime30,
        public bool $quiet,
        public bool $canManage,
    ) {}

    /**
     * @param  list<array{date: string, up: int, total: int}>  $days
     */
    public static function fromMonitor(Monitor $monitor, array $days, ?float $uptime30, bool $quiet, bool $canManage): self
    {
        $expected = is_array($monitor->expected) ? array_values(array_filter($monitor->expected, 'is_string')) : null;
        $detail = $monitor->last_value['detail'] ?? null;

        return new self(
            id: $monitor->id,
            kind: $monitor->kind,
            kindLabel: $monitor->kind->label(),
            target: $monitor->target,
            expected: $expected,
            intervalMinutes: $monitor->interval_minutes,
            enabled: $monitor->enabled,
            status: $monitor->status,
            statusLabel: $monitor->status->label(),
            detail: is_string($detail) ? Probe::readable($detail) : null,
            lastCheckedAt: $monitor->last_checked_at?->toIso8601String(),
            lastChangedAt: $monitor->last_changed_at?->toIso8601String(),
            days: $days,
            uptime30: $uptime30,
            quiet: $quiet,
            canManage: $canManage,
        );
    }
}
