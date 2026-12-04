<?php

namespace App\Support\Monitors;

/**
 * Finds the addresses a host name stands for, before a monitor connects to it. An interface so
 * tests never depend on real DNS.
 */
interface AddressResolver
{
    /** @return list<string> IPv4 and IPv6 addresses; empty when the name is not found. */
    public function addresses(string $host): array;
}
