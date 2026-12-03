<?php

namespace App\Support\Monitors;

class SystemDnsResolver implements DnsResolver
{
    public function mx(string $host): array
    {
        $records = @dns_get_record($host, DNS_MX);

        return is_array($records) ? array_values(array_unique(array_map(
            fn (array $record): string => rtrim(mb_strtolower((string) ($record['target'] ?? '')), '.'),
            $records,
        ))) : [];
    }

    public function a(string $host): array
    {
        $records = @dns_get_record($host, DNS_A);

        return is_array($records) ? array_values(array_unique(array_map(fn (array $record): string => (string) ($record['ip'] ?? ''), $records))) : [];
    }
}
