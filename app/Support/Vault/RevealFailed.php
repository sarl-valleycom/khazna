<?php

namespace App\Support\Vault;

use RuntimeException;

/**
 * What is reported when revealing a secret fails (VLT-20): the credential and the kind of
 * failure, nothing else. Never chained to the original exception, whose message, trace or
 * bindings could carry the decrypted value or the request body.
 */
class RevealFailed extends RuntimeException
{
    public static function for(int $credentialId, \Throwable $cause): self
    {
        return new self("Revealing credential {$credentialId} failed (".$cause::class.').');
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        return [];
    }
}
