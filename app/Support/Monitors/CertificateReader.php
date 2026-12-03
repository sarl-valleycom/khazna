<?php

namespace App\Support\Monitors;

use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Reads a host's TLS certificate. An interface so tests and the runner never depend on the
 * network for anything but the real reader.
 */
interface CertificateReader
{
    /**
     * @return array{valid_to: CarbonImmutable, issuer: string, verified: bool}
     *
     * @throws RuntimeException When no certificate could be read.
     */
    public function read(string $host, int $port = 443): array;
}
