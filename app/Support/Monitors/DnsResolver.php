<?php

namespace App\Support\Monitors;

interface DnsResolver
{
    /** @return list<string> Mail hosts, lowercase, without the trailing dot. */
    public function mx(string $host): array;

    /** @return list<string> IPv4 addresses. */
    public function a(string $host): array;
}
