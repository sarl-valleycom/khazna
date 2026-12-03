<?php

namespace App\Console\Commands;

use App\Models\Credential;
use App\Support\Vault\VaultCipher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Re-encrypts every credential with the current key (VLT-03), removed ones included: one row
 * per transaction, so a run stopped halfway resumes where it stopped. The old key may leave
 * .env only once this reports zero rows on old versions.
 */
class VaultRotateKeyCommand extends Command
{
    protected $signature = 'vault:rotate-key';

    protected $description = 'Re-encrypt every credential with the current VAULT_KEY, one row at a time';

    public function handle(VaultCipher $cipher): int
    {
        if (! $cipher->configured()) {
            $this->error('The vault is not configured: set VAULT_KEY first.');

            return self::FAILURE;
        }

        $current = $cipher->currentVersion();
        $stale = fn () => Credential::withTrashed()->whereNotNull('secret_ciphertext')->where('key_version', '!=', $current);
        $total = $stale()->count();

        $this->info("Re-encrypting {$total} credential(s) with key version {$current}.");

        $done = 0;
        $failed = [];
        $bar = $this->output->createProgressBar($total);

        foreach ($stale()->select('id')->orderBy('id')->lazyById(100) as $row) {
            try {
                DB::transaction(function () use ($cipher, $row, &$done): void {
                    $credential = Credential::withTrashed()->lockForUpdate()->find($row->id);

                    if ($credential === null || ! $cipher->isStale($credential)) {
                        return;
                    }

                    $cipher->seal($credential, $cipher->open($credential));
                    $credential->saveQuietly();
                    $done++;
                });
            } catch (Throwable $exception) {
                // The message names the row and the key version, never a secret.
                $failed[] = "#{$row->id}: ".$exception->getMessage();
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $left = $stale()->count();
        $this->info("Re-encrypted: {$done}. Rows still on old versions: {$left}.");

        foreach ($failed as $line) {
            $this->warn($line);
        }

        if ($left > 0) {
            $this->error('Keep the old key in VAULT_PREVIOUS_KEYS until this reports zero.');

            return self::FAILURE;
        }

        $this->comment('Every credential uses the current key: the old key can leave .env (keep its offline copy until the next backup restore test passes).');

        return self::SUCCESS;
    }
}
