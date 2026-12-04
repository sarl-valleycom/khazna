<?php

namespace App\Support\Monitors;

/**
 * Where a monitor may connect: the public internet only. Owners and technicians type monitor
 * targets, and a check reports what it found, so a target inside our own network (the
 * server itself, the database, the office router, a cloud metadata service) would let
 * anyone who can edit a monitor look around it. A host is refused when it is, or resolves
 * to, a loopback, private, link-local, shared, reserved or multicast address.
 */
class PublicHost
{
    /** Never public. IPv4 inside IPv6 (mapped, compatible, NAT64) is judged as IPv4. */
    private const BLOCKED = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
        '::/96',
        '64:ff9b:1::/48',
        '100::/64',
        '2001::/32',
        '2001:db8::/32',
        '2002::/16',
        'fc00::/7',
        'fe80::/10',
        'fec0::/10',
        'ff00::/8',
    ];

    public function __construct(private readonly AddressResolver $resolver) {}

    /**
     * The host's addresses, every one of them public, to connect to exactly those.
     *
     * @return list<string> Empty when the name is not found.
     *
     * @throws BlockedHost
     */
    public function addresses(string $host): array
    {
        $host = self::ascii($host);

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            throw self::blocked();
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (! self::isPublic($host)) {
                throw self::blocked();
            }

            return [$host];
        }

        // Numbers that are not a plain dotted address ("2130706433", "0x7f.1", "127.1") are
        // read as IPv4 by the network libraries. No website is reached that way. A zone or a
        // colon has no place in a host name either.
        if (preg_match('/^(0x[0-9a-f]*|[0-9]+)(\.(0x[0-9a-f]*|[0-9]+))*$/i', $host) === 1 || preg_match('/[%:\/\\\\@\s]/', $host) === 1) {
            throw self::blocked();
        }

        $addresses = array_values(array_filter($this->resolver->addresses($host), fn (string $address): bool => $address !== ''));

        foreach ($addresses as $address) {
            if (! self::isPublic($address)) {
                throw self::blocked();
            }
        }

        return $addresses;
    }

    /**
     * The host as DNS and TLS know it: lower case, no trailing dot, and an internationalized
     * name ("café.example", "مثال.dz") in its xn-- form, which the system resolver needs.
     */
    public static function ascii(string $host): string
    {
        $host = rtrim(mb_strtolower(trim($host, " \t\n\r\0\x0B[]")), '.');

        if ($host === '' || mb_check_encoding($host, 'ASCII')) {
            return $host;
        }

        $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

        return is_string($ascii) && $ascii !== '' ? $ascii : $host;
    }

    public static function isPublic(string $address): bool
    {
        $packed = @inet_pton($address);

        if ($packed === false) {
            return false;
        }

        // IPv4-mapped (::ffff:a.b.c.d) and NAT64 (64:ff9b::a.b.c.d) addresses reach an IPv4 one.
        if (strlen($packed) === 16 && (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff") || str_starts_with($packed, "\0\x64\xff\x9b".str_repeat("\0", 8)))) {
            $inner = inet_ntop(substr($packed, 12));

            return $inner !== false && self::isPublic($inner);
        }

        foreach (self::BLOCKED as $range) {
            if (self::within($packed, $range)) {
                return false;
            }
        }

        return true;
    }

    public static function blocked(): BlockedHost
    {
        return new BlockedHost(__('Not a public address: monitors only check what anyone on the internet can reach'));
    }

    private static function within(string $packed, string $range): bool
    {
        [$base, $bits] = explode('/', $range);
        $network = (string) inet_pton($base);

        if (strlen($network) !== strlen($packed)) {
            return false;
        }

        $bytes = intdiv((int) $bits, 8);
        $rest = (int) $bits % 8;

        if (substr($packed, 0, $bytes) !== substr($network, 0, $bytes)) {
            return false;
        }

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packed[$bytes]) & $mask) === (ord($network[$bytes]) & $mask);
    }
}
