<?php

namespace App\Support\Vault;

use App\Models\Credential;
use Illuminate\Encryption\Encrypter;
use JsonException;
use SensitiveParameter;

/**
 * Encrypts and decrypts credential secrets with VAULT_KEY, never APP_KEY (VLT-01, VLT-02).
 *
 * AES-256-GCM through Laravel's Encrypter. The plaintext is {"id": <credential id>, "v":
 * <secret>}: decryption checks the id against the row, so a ciphertext copied onto another
 * credential does not open there. Each row records the key version it was written with, and
 * older versions stay readable from VAULT_PREVIOUS_KEYS during a rotation (VLT-03).
 *
 * Secrets pass through here as #[SensitiveParameter], so a stack trace never shows them.
 */
final class VaultCipher
{
    private const CIPHER = 'aes-256-gcm';

    /** @var array<int, Encrypter> */
    private array $encrypters = [];

    /** Whether a usable current key is set. Without it the vault is off; the app is not. */
    public function configured(): bool
    {
        return $this->key($this->currentVersion()) !== null;
    }

    public function currentVersion(): int
    {
        return max(1, (int) config('vault.version', 1));
    }

    /**
     * The key versions this server can read: the current one and any previous ones.
     *
     * @return list<int>
     */
    public function readableVersions(): array
    {
        $versions = array_keys($this->keys());
        sort($versions);

        return $versions;
    }

    /**
     * Encrypts the secret for this row with the current key and stores it on the model
     * (not saved: the caller saves inside its transaction).
     */
    public function seal(Credential $credential, #[SensitiveParameter] string $secret): void
    {
        if (! $credential->exists) {
            throw new VaultException('A credential is saved before its secret is sealed: the ciphertext is bound to its id.');
        }

        $version = $this->currentVersion();

        $credential->forceFill([
            'secret_ciphertext' => $this->encrypter($version)->encryptString($this->plaintext($credential->id, $secret)),
            'key_version' => $version,
        ]);
    }

    /** The secret of this row. Throws a VaultException that never carries the value. */
    public function open(Credential $credential): string
    {
        $ciphertext = $credential->secret_ciphertext;
        $version = $credential->key_version;

        if ($ciphertext === null || $version === null) {
            throw new VaultException("Credential {$credential->id} has no secret.");
        }

        try {
            $plaintext = $this->encrypter($version)->decryptString($ciphertext);
            $data = json_decode($plaintext, true, 4, JSON_THROW_ON_ERROR);
        } catch (VaultException $exception) {
            throw $exception;
        } catch (\Throwable) {
            // Not chained: the previous exception's trace could hold the plaintext.
            throw new VaultException("Credential {$credential->id} could not be decrypted with key version {$version}.");
        }

        if (! is_array($data) || ($data['id'] ?? null) !== $credential->id || ! is_string($data['v'] ?? null)) {
            throw new VaultException("Credential {$credential->id} holds a ciphertext made for another row.");
        }

        return $data['v'];
    }

    /** Whether this row is written with an older key than the current one. */
    public function isStale(Credential $credential): bool
    {
        return $credential->secret_ciphertext !== null && $credential->key_version !== $this->currentVersion();
    }

    /** A new random key, base64, for VAULT_KEY. */
    public static function generateKey(): string
    {
        return base64_encode(Encrypter::generateKey(self::CIPHER));
    }

    private function plaintext(int $id, #[SensitiveParameter] string $secret): string
    {
        try {
            return json_encode(['id' => $id, 'v' => $secret], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            throw new VaultException('The secret is not valid text (UTF-8).');
        }
    }

    private function encrypter(int $version): Encrypter
    {
        if (isset($this->encrypters[$version])) {
            return $this->encrypters[$version];
        }

        $key = $this->key($version);

        if ($key === null) {
            throw new VaultException($version === $this->currentVersion()
                ? 'The vault is not configured: VAULT_KEY is missing or is not 32 bytes in base64.'
                : "No key for version {$version}: add it to VAULT_PREVIOUS_KEYS.");
        }

        return $this->encrypters[$version] = new Encrypter($key, self::CIPHER);
    }

    private function key(int $version): ?string
    {
        return $this->keys()[$version] ?? null;
    }

    /**
     * Raw 32-byte keys by version: the previous ones, then the current one over them.
     *
     * @return array<int, string>
     */
    private function keys(): array
    {
        $keys = [];

        foreach (explode(',', (string) config('vault.previous', '')) as $entry) {
            [$version, $encoded] = array_pad(explode(':', trim($entry), 2), 2, null);
            $raw = self::decode($encoded);

            if (ctype_digit((string) $version) && $raw !== null) {
                $keys[(int) $version] = $raw;
            }
        }

        $current = self::decode(config('vault.key'));

        if ($current !== null) {
            $keys[$this->currentVersion()] = $current;
        }

        return $keys;
    }

    private static function decode(mixed $encoded): ?string
    {
        if (! is_string($encoded) || trim($encoded) === '') {
            return null;
        }

        $encoded = trim($encoded);

        if (str_starts_with($encoded, 'base64:')) {
            $encoded = substr($encoded, 7);
        }

        $raw = base64_decode($encoded, true);

        return $raw !== false && strlen($raw) === 32 ? $raw : null;
    }
}
