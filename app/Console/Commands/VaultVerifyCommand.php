<?php

namespace App\Console\Commands;

use App\Models\Credential;
use App\Support\Vault\VaultCipher;
use Illuminate\Console\Command;
use Throwable;

/**
 * Checks that every stored secret decrypts with the keys on this server (VLT-04). Run by the
 * monthly backup restore test against the restored copy (--connection). Prints counts and
 * row ids, never a value.
 */
class VaultVerifyCommand extends Command
{
    protected $signature = 'vault:verify {--connection= : Database connection to read, e.g. a restored backup}';

    protected $description = 'Decrypt every credential and report how many open, without printing any secret';

    public function handle(VaultCipher $cipher): int
    {
        if (! $cipher->configured()) {
            $this->error('The vault is not configured: set VAULT_KEY first.');

            return self::FAILURE;
        }

        $connection = $this->option('connection');
        $query = Credential::on(is_string($connection) && $connection !== '' ? $connection : null)
            ->withTrashed()
            ->whereNotNull('secret_ciphertext')
            ->orderBy('id');

        $ok = 0;
        $failed = [];
        $versions = [];

        foreach ($query->lazyById(100) as $credential) {
            $versions[(int) $credential->key_version] = ($versions[(int) $credential->key_version] ?? 0) + 1;

            try {
                $cipher->open($credential);
                $ok++;
            } catch (Throwable $exception) {
                $failed[] = "#{$credential->id}: ".$exception->getMessage();
            }
        }

        ksort($versions);
        $this->info('Decrypted: '.$ok.'. Failed: '.count($failed).'.');
        $this->line('By key version: '.($versions === [] ? 'none' : implode(', ', array_map(
            fn (int $version, int $count): string => "v{$version}: {$count}",
            array_keys($versions),
            $versions,
        ))));

        foreach ($failed as $line) {
            $this->warn($line);
        }

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
