<?php

namespace App\Support\Vault;

use App\Enums\CredentialAction;
use App\Enums\RevealDenial;
use App\Models\Credential;
use App\Models\CredentialAccessLog;
use App\Models\User;
use App\Support\AlgerianDate;
use Illuminate\Http\Request;

/**
 * Writes the vault access log (VLT-10): who, what, why, from where. The reason is what the
 * person typed, kept short; nothing else from the request is stored.
 */
final class AccessLog
{
    public static function write(
        Credential $credential,
        User $user,
        CredentialAction $action,
        ?string $reason = null,
        ?RevealDenial $denial = null,
    ): CredentialAccessLog {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return CredentialAccessLog::query()->create([
            'credential_id' => $credential->id,
            'user_id' => $user->id,
            'action' => $action,
            'reason' => self::clip($reason, 500),
            'denial' => $denial,
            'ip' => $request instanceof Request ? $request->ip() : null,
            'user_agent' => $request instanceof Request ? self::clip($request->userAgent(), 500) : null,
            'created_at' => AlgerianDate::now()->utc(),
        ]);
    }

    /** Reveals by this person in the last hour, for the rate limit (VLT-09). */
    public static function revealsInLastHour(User $user): int
    {
        return CredentialAccessLog::query()
            ->where('user_id', $user->id)
            ->where('action', CredentialAction::Revealed->value)
            ->where('created_at', '>', AlgerianDate::now()->utc()->subHour())
            ->count();
    }

    private static function clip(?string $value, int $length): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === null || $value === '' ? null : mb_substr($value, 0, $length);
    }
}
