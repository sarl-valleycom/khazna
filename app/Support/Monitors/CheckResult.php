<?php

namespace App\Support\Monitors;

use App\Enums\MonitorStatus;

/** What one check found. Only up, warning or down: "unknown" is a monitor never checked. */
final readonly class CheckResult
{
    /** @param array<string, mixed> $value */
    public function __construct(
        public MonitorStatus $status,
        public array $value = [],
        public ?int $latencyMs = null,
        public ?string $detail = null,
    ) {}

    /** @param array<string, mixed> $value */
    public static function up(array $value = [], ?int $latencyMs = null): self
    {
        return new self(MonitorStatus::Up, $value, $latencyMs);
    }

    /** @param array<string, mixed> $value */
    public static function warning(string $detail, array $value = [], ?int $latencyMs = null): self
    {
        return new self(MonitorStatus::Warning, [...$value, 'detail' => $detail], $latencyMs, $detail);
    }

    /** @param array<string, mixed> $value */
    public static function down(string $detail, array $value = [], ?int $latencyMs = null): self
    {
        return new self(MonitorStatus::Down, [...$value, 'detail' => $detail], $latencyMs, $detail);
    }
}
