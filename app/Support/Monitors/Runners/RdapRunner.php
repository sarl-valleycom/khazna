<?php

namespace App\Support\Monitors\Runners;

use App\Models\Monitor;
use App\Support\AlgerianDate;
use App\Support\Monitors\CheckResult;
use App\Support\Monitors\MonitorRunner;
use App\Support\Monitors\Probe;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

/**
 * The registry's expiry date of a domain, from its RDAP server found through the IANA
 * bootstrap file (MON-02). The date is only proposed on the domain's deadline: a person
 * confirms it.
 */
class RdapRunner implements MonitorRunner
{
    public const BOOTSTRAP_URL = 'https://data.iana.org/rdap/dns.json';

    public function run(Monitor $monitor): CheckResult
    {
        $domain = $monitor->host();
        $server = $this->server($domain);

        if ($server === null) {
            return CheckResult::warning(__('The registry of this domain has no RDAP server'), ['no_server' => true]);
        }

        try {
            $response = Probe::http()->acceptJson()->get(rtrim($server, '/').'/domain/'.$domain);
        } catch (ConnectionException) {
            return CheckResult::down(__('The registry did not answer'));
        }

        if ($response->status() === 404) {
            return CheckResult::down(__('The registry does not know this domain'));
        }

        if (! $response->successful()) {
            return CheckResult::down(__('The registry answered HTTP :code', ['code' => $response->status()]));
        }

        foreach ((array) $response->json('events', []) as $event) {
            if (is_array($event) && ($event['eventAction'] ?? null) === 'expiration' && is_string($event['eventDate'] ?? null)) {
                $expiresOn = AlgerianDate::toAlgiers($event['eventDate'])->toDateString();

                return CheckResult::up(['expires_on' => $expiresOn]);
            }
        }

        return CheckResult::warning(__('The registry gives no expiry date'));
    }

    private function server(string $domain): ?string
    {
        $tld = mb_strtolower((string) last(explode('.', $domain)));

        /** @var array<string, string> $servers */
        $servers = Cache::remember('rdap:bootstrap', now()->addDay(), function (): array {
            try {
                $services = Probe::http()->acceptJson()->get(self::BOOTSTRAP_URL)->json('services', []);
            } catch (ConnectionException) {
                return [];
            }

            $map = [];

            foreach ((array) $services as $service) {
                if (is_array($service) && is_array($service[0] ?? null) && is_array($service[1] ?? null) && is_string($service[1][0] ?? null)) {
                    foreach ($service[0] as $suffix) {
                        $map[mb_strtolower((string) $suffix)] = $service[1][0];
                    }
                }
            }

            return $map;
        });

        return $servers[$tld] ?? null;
    }
}
