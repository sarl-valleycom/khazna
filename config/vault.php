<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Vault key (VLT-01)
    |--------------------------------------------------------------------------
    |
    | 32 random bytes, base64, separate from APP_KEY: `php artisan vault:key` prints one.
    | Without it the vault pages say "vault not configured" and the rest of Khazna works.
    | The owner keeps an offline copy (deploy/vault.md): without it, secrets are lost.
    |
    */

    'key' => env('VAULT_KEY'),

    'version' => (int) env('VAULT_KEY_VERSION', 1),

    /*
    |--------------------------------------------------------------------------
    | Previous keys, during a rotation (VLT-03)
    |--------------------------------------------------------------------------
    |
    | "1:base64key,2:base64key". Rows still encrypted with an older version are read with
    | these until `php artisan vault:rotate-key` reports zero rows left on them.
    |
    */

    'previous' => env('VAULT_PREVIOUS_KEYS', ''),

    /*
    |--------------------------------------------------------------------------
    | Revealing a secret (VLT-09)
    |--------------------------------------------------------------------------
    */

    // The password must have been confirmed this recently.
    'password_confirm_seconds' => 900,

    // Reveals allowed per user in an hour; the next one is refused with 429.
    'reveals_per_hour' => 30,

    // How long the interface shows a revealed value.
    'show_seconds' => 30,

    // Suggested rotation for high sensitivity credentials, in days (VLT-13).
    'suggested_rotation_days' => 180,

];
