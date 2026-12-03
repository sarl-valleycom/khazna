<?php

namespace App\Actions\Monitors;

use App\Enums\MonitorKind;
use App\Enums\MonitorStatus;
use App\Enums\ServiceKind;
use App\Models\Monitor;
use App\Models\Service;

/**
 * Gives a live service the checks of its kind (architecture 5, MON-01). A kind already
 * monitored is left alone, even when someone disabled it. Expected DNS values are learned on
 * the first check, so nothing has to be typed in.
 */
class EnsureDefaultMonitors
{
    /** @return list<Monitor> The monitors created. */
    public function handle(Service $service): array
    {
        $created = [];

        foreach ($this->defaults($service) as [$kind, $target]) {
            if ($target === null || Monitor::query()->where('service_id', $service->id)->where('kind', $kind->value)->exists()) {
                continue;
            }

            $created[] = Monitor::query()->create([
                'service_id' => $service->id,
                'kind' => $kind,
                'target' => $target,
                'interval_minutes' => $kind->defaultInterval(),
                'enabled' => true,
                'status' => MonitorStatus::Unknown,
            ]);
        }

        return $created;
    }

    /** @return list<array{0: MonitorKind, 1: string|null}> */
    public function defaults(Service $service): array
    {
        $host = $service->hostname;
        $details = is_array($service->details) ? $service->details : [];
        $url = is_string($details['url'] ?? null) && $details['url'] !== '' ? $details['url'] : ($host !== null ? 'https://'.$host : null);

        return match ($service->kind) {
            // No reliable public source for .dz expiry dates yet (open question 5).
            ServiceKind::Domain => $host !== null && ! str_ends_with($host, '.dz')
                ? [[MonitorKind::DnsA, $host], [MonitorKind::RdapExpiry, $host]]
                : [[MonitorKind::DnsA, $host]],
            ServiceKind::Hosting => [[MonitorKind::Http, $host !== null ? 'https://'.$host : null]],
            ServiceKind::Email => [[MonitorKind::DnsMx, $host]],
            ServiceKind::Website, ServiceKind::WebApp => [
                [MonitorKind::Http, $url],
                [MonitorKind::Ssl, $url !== null ? (parse_url($url, PHP_URL_HOST) ?: $host) : $host],
            ],
            ServiceKind::IosApp => [[MonitorKind::AppStoreVersion, $service->identifier]],
            default => [],
        };
    }
}
