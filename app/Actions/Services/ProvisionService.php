<?php

namespace App\Actions\Services;

use App\Actions\Deadlines\EnsureDefaultDeadlines;
use App\Actions\Monitors\EnsureDefaultMonitors;
use App\Models\Service;

/** A service going live gets its kind's deadlines and monitors (DL-01, MON-01). */
class ProvisionService
{
    public function __construct(
        private readonly EnsureDefaultDeadlines $deadlines,
        private readonly EnsureDefaultMonitors $monitors,
    ) {}

    /** @param array<string, string|null> $deadlineDates Deadline kind => Y-m-d, from the form. */
    public function handle(Service $service, array $deadlineDates = []): void
    {
        $this->deadlines->handle($service, $deadlineDates);
        $this->monitors->handle($service);
    }
}
