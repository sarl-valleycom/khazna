<?php

namespace App\Support\Monitors;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * The peer certificate captured on a TLS socket (MON-02), checked against the host name. It
 * connects only to the host's public addresses, found once and used as found (PublicHost).
 */
class StreamCertificateReader implements CertificateReader
{
    public function __construct(private readonly PublicHost $hosts) {}

    public function read(string $host, int $port = 443): array
    {
        // The certificate names the xn-- form of an internationalized host.
        $host = PublicHost::ascii($host);

        // Throws BlockedHost, a RuntimeException: the check reads it as down, with its message.
        $addresses = $this->hosts->addresses($host);

        if ($addresses === []) {
            throw new RuntimeException(__('Name not found'));
        }

        $verified = true;
        $certificate = $this->capture($host, $addresses, $port, true);

        // An invalid chain still has a certificate to read, so the expiry can be shown.
        if ($certificate === null) {
            $verified = false;
            $certificate = $this->capture($host, $addresses, $port, false);
        }

        if ($certificate === null) {
            throw new RuntimeException(__('No certificate could be read from :host.', ['host' => $host]));
        }

        $parsed = openssl_x509_parse($certificate);

        if (! is_array($parsed) || ! isset($parsed['validTo_time_t'])) {
            throw new RuntimeException(__('The certificate of :host could not be read.', ['host' => $host]));
        }

        $issuer = is_array($parsed['issuer'] ?? null) ? (string) ($parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? '') : '';

        return [
            'valid_to' => CarbonImmutable::createFromTimestampUTC((int) $parsed['validTo_time_t']),
            'issuer' => $issuer,
            'verified' => $verified,
        ];
    }

    /** @param  list<string>  $addresses */
    private function capture(string $host, array $addresses, int $port, bool $verify): mixed
    {
        foreach ($addresses as $address) {
            // The address connects; the host name is still what the certificate must match.
            $context = stream_context_create(['ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => $verify,
                'verify_peer_name' => $verify,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ]]);

            $remote = 'ssl://'.(str_contains($address, ':') ? '['.$address.']' : $address).':'.$port;
            $client = @stream_socket_client($remote, $errno, $error, Probe::TIMEOUT_SECONDS, STREAM_CLIENT_CONNECT, $context);

            if ($client === false) {
                continue;
            }

            $params = stream_context_get_params($client);
            fclose($client);

            return $params['options']['ssl']['peer_certificate'] ?? null;
        }

        return null;
    }
}
