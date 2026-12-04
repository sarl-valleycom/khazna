<?php

namespace App\Actions\Credentials;

use App\Enums\Capability;
use App\Enums\CredentialAction;
use App\Enums\CredentialSensitivity;
use App\Enums\RevealDenial;
use App\Models\Credential;
use App\Models\User;
use App\Support\Vault\AccessLog;
use App\Support\Vault\RevealFailed;
use App\Support\Vault\VaultCipher;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;
use Throwable;

/**
 * Reveals one secret (VLT-09), after these checks, in this order: vault access; two-factor
 * authentication on the account; a password confirmed in the last 15 minutes; a reason for a
 * high sensitivity credential; fewer than 30 reveals in the last hour. Every reveal and every
 * refusal writes an access-log row (VLT-10); a reveal is not a timeline event.
 *
 * A failure after the checks is reported as RevealFailed, which names the credential and the
 * kind of error only (VLT-20).
 */
class RevealCredential
{
    public function __construct(private readonly VaultCipher $cipher) {}

    /** @throws RevealRefused */
    public function handle(User $user, Credential $credential, #[SensitiveParameter] ?string $reason, Session $session): string
    {
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        $denial = $this->blocker($user, $credential, $session)
            ?? ($credential->sensitivity === CredentialSensitivity::High && $reason === null ? RevealDenial::Reason : null);

        if ($denial !== null) {
            $this->refuse($credential, $user, $reason, $denial);
        }

        try {
            [$value, $denial] = DB::transaction(function () use ($user, $credential, $reason): array {
                // One reveal at a time per person, so the hourly count cannot be raced.
                User::query()->whereKey($user->id)->lockForUpdate()->value('id');

                if (AccessLog::revealsInLastHour($user) >= (int) config('vault.reveals_per_hour', 30)) {
                    AccessLog::write($credential, $user, CredentialAction::Denied, $reason, RevealDenial::RateLimit);

                    return [null, RevealDenial::RateLimit];
                }

                $value = $this->cipher->open($credential);
                AccessLog::write($credential, $user, CredentialAction::Revealed, $reason);

                return [$value, null];
            });
        } catch (Throwable $exception) {
            report(RevealFailed::for($credential->id, $exception));
            $this->refuse($credential, $user, $reason, RevealDenial::Error);
        }

        if ($denial !== null || ! is_string($value)) {
            throw new RevealRefused($denial ?? RevealDenial::Error);
        }

        return $value;
    }

    /**
     * What would refuse a reveal before any reason is asked: the vault, access, two-factor
     * authentication, the password. Reveals and logs nothing, so the dialog can ask first and
     * go straight to the step that is missing, rather than logging a refusal on every open.
     */
    public function blocker(User $user, Credential $credential, Session $session): ?RevealDenial
    {
        return match (true) {
            ! $this->cipher->configured() => RevealDenial::NotConfigured,
            // A deleted client's credentials are listed nowhere: nobody reveals them either.
            ! $user->hasCapability(Capability::VaultUse), ! $credential->client()->exists() => RevealDenial::NoAccess,
            ! $user->hasEnabledTwoFactorAuthentication() => RevealDenial::TwoFactor,
            ! self::passwordRecentlyConfirmed($session) => RevealDenial::Password,
            default => null,
        };
    }

    /** Laravel's password confirmation, within the vault's 15 minutes rather than the app's 3 hours. */
    public static function passwordRecentlyConfirmed(Session $session): bool
    {
        $confirmedAt = (int) $session->get('auth.password_confirmed_at', 0);

        return Date::now()->unix() - $confirmedAt < (int) config('vault.password_confirm_seconds', 900);
    }

    private function refuse(Credential $credential, User $user, ?string $reason, RevealDenial $denial): never
    {
        try {
            AccessLog::write($credential, $user, CredentialAction::Denied, $reason, $denial);
        } catch (Throwable $exception) {
            report(RevealFailed::for($credential->id, $exception));
        }

        throw new RevealRefused($denial);
    }
}
