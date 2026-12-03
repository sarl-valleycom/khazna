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
        $servers = $this->servers();

        if ($servers === null) {
            return CheckResult::warning(__('The list of registry servers could not be read; it is tried again in a few minutes'));
        }

        $server = $servers[mb_strtolower((string) last(explode('.', $domain)))] ?? null;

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

    /**
     * The IANA bootstrap file as top-level domain => RDAP server, kept a day. A failed read is
     * not kept as an empty list: it is retried after a few minutes.
     *
     * @return array<string, string>|null Null while the file cannot be read.
     */
    private function servers(): ?array
    {
        $cached = Cache::get('rdap:bootstrap');

        if (is_array($cached) && $cached !== []) {
            /** @var array<string, string> $cached */
            return $cached;
        }

        if (Cache::has('rdap:bootstrap:failed')) {
            return null;
        }

        try {
            $response = Probe::http()->acceptJson()->get(self::BOOTSTRAP_URL);
            $services = $response->successful() ? $response->json('services', []) : [];
        } catch (ConnectionException) {
            $services = [];
        }

        $map = [];

        foreach ((array) $services as $service) {
            if (is_array($service) && is_array($service[0] ?? null) && is_array($service[1] ?? null) && is_string($service[1][0] ?? null)) {
                foreach ($service[0] as $suffix) {
                    $map[mb_strtolower((string) $suffix)] = $service[1][0];
                }
            }
        }

        if ($map === []) {
            Cache::put('rdap:bootstrap:failed', true, now()->addMinutes(10));

            return null;
        }

        Cache::put('rdap:bootstrap', $map, now()->addDay());

        return $map;
    }
}
