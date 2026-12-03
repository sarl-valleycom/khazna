<?php

namespace App\Console\Commands;

use App\Support\Vault\VaultCipher;
use Illuminate\Console\Command;

/** Prints a new vault key (VLT-01). Writes nothing: the owner puts it in .env and keeps an offline copy. */
class VaultKeyCommand extends Command
{
    protected $signature = 'vault:key';

    protected $description = 'Print a new random VAULT_KEY (32 bytes, base64); nothing is written';

    public function handle(VaultCipher $cipher): int
    {
        $this->line(VaultCipher::generateKey());
        $this->newLine();
        $this->comment($cipher->configured()
            ? 'A vault key is already set. To rotate: move it to VAULT_PREVIOUS_KEYS as "'.$cipher->currentVersion().':<key>", set this one as VAULT_KEY with VAULT_KEY_VERSION='.($cipher->currentVersion() + 1).', then run vault:rotate-key (deploy/vault.md).'
            : 'Set it as VAULT_KEY in .env, and keep an offline copy before storing any credential (deploy/vault.md).');

        return self::SUCCESS;
    }
}
