<?php

namespace App\Support\Monitors;

class SystemAddressResolver implements AddressResolver
{
    public function addresses(string $host): array
    {
        // The system resolver, as cURL uses it: the hosts file included, so a name it maps to
        // a private address is caught too. IPv6 comes from DNS.
        $v4 = @gethostbynamel($host);
        $v6 = @dns_get_record($host, DNS_AAAA);

        return array_values(array_unique([
            ...(is_array($v4) ? $v4 : []),
            ...(is_array($v6) ? array_map(fn (array $record): string => (string) ($record['ipv6'] ?? ''), $v6) : []),
        ]));
    }
}
