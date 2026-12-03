<?php

namespace App\Support;

/**
 * A domain name as Khazna stores it, so services on one domain group together and search
 * finds them however they were typed: lowercase, no scheme, port, path, "www." or final dot.
 * "https://WWW.Example.dz/contact" becomes "example.dz".
 */
final class Hostname
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $host = mb_strtolower(trim($value));

        if ($host === '') {
            return null;
        }

        $host = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host) ?? $host;
        // Credentials, then path, query and fragment, then the port.
        $host = preg_replace('#^[^/@]*@#', '', $host) ?? $host;
        $host = preg_split('#[/?\#]#', $host)[0] ?? $host;
        $host = preg_replace('#:\d+$#', '', $host) ?? $host;
        $host = rtrim($host, '.');

        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return $host === '' ? null : $host;
    }

    /** A plausible domain name: labels of letters, digits and hyphens, with a dot. Accented names stay allowed. */
    public static function isValid(string $host): bool
    {
        if (strlen($host) > 253 || ! str_contains($host, '.')) {
            return false;
        }

        foreach (explode('.', $host) as $label) {
            if ($label === '' || mb_strlen($label) > 63 || preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N}-]*[\p{L}\p{N}])?$/u', $label) !== 1) {
                return false;
            }
        }

        return true;
    }
}
