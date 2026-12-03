<?php

namespace App\Actions\Credentials;

use App\Enums\RevealDenial;
use RuntimeException;

/** A reveal that did not happen, and what the person can do about it (VLT-09, VLT-19). */
class RevealRefused extends RuntimeException
{
    public function __construct(public readonly RevealDenial $denial)
    {
        parent::__construct($this->text());
    }

    public function status(): int
    {
        return match ($this->denial) {
            RevealDenial::NotConfigured => 503,
            RevealDenial::NoAccess, RevealDenial::TwoFactor => 403,
            RevealDenial::Password => 423,
            RevealDenial::Reason => 422,
            RevealDenial::RateLimit => 429,
            RevealDenial::Error => 500,
        };
    }

    /** Where to fix it, when there is somewhere to go. */
    public function link(): ?string
    {
        return $this->denial === RevealDenial::TwoFactor ? '/settings/security' : null;
    }

    private function text(): string
    {
        return match ($this->denial) {
            RevealDenial::NotConfigured => __('The vault is not configured on this server.'),
            RevealDenial::NoAccess => __('You do not have vault access.'),
            RevealDenial::TwoFactor => __('Turn on two-factor authentication to reveal secrets.'),
            RevealDenial::Password => __('Confirm your password to reveal secrets.'),
            RevealDenial::Reason => __('Say why you need this secret.'),
            RevealDenial::RateLimit => __('You revealed :count secrets in the last hour. Try again later.', ['count' => (int) config('vault.reveals_per_hour', 30)]),
            RevealDenial::Error => __('This secret could not be decrypted. The problem was reported.'),
        };
    }
}
