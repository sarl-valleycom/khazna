<?php

namespace App\Auth;

use App\Models\User;
use App\Support\GuessLimiter;
use App\Support\ShortCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The 4-digit code a user can log in with on its own, without their email.
 *
 * The code alone has to find its user, so every code is different. The app
 * makes the code (the user cannot pick it): letting people pick would mean
 * telling them "that code is taken", which gives away someone else's code.
 * Lookups use a keyed hash (HMAC with the app key), so a database copy alone
 * does not reveal the codes.
 *
 * Only 10,000 codes exist, so wrong codes are tightly limited, per address and
 * across the whole site. When the site-wide limit is hit, code login pauses for
 * everyone until the window ends; email and password still work. The counting
 * itself is GuessLimiter's, shared with the attendance page.
 */
final class LoginCode
{
    public const LENGTH = 4;

    /** Wrong codes allowed from one address, then a pause for that address. */
    public const FAILS_PER_MINUTE = 5;

    public const FAILS_PER_HOUR = 20;

    /** Wrong codes allowed across every address, then code login pauses for everyone. */
    public const FAILS_PER_HOUR_ALL = 30;

    public const FAILS_PER_DAY_ALL = 100;

    /** Makes a new code for the user, replacing any old one, and returns it. */
    public function generate(User $user): string
    {
        for ($try = 0; $try < 50; $try++) {
            $code = ShortCode::random(self::LENGTH);
            $hash = $this->hash($code);

            if (User::query()->where('login_code_hash', $hash)->exists()) {
                continue;
            }

            try {
                $user->forceFill([
                    'login_code_hash' => $hash,
                    'login_code_set_at' => now(),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                // Someone else got the same code at the same moment: pick again.
                continue;
            }

            return $code;
        }

        throw new RuntimeException('Could not find a free login code.');
    }

    public function remove(User $user): void
    {
        $user->forceFill([
            'login_code_hash' => null,
            'login_code_set_at' => null,
        ])->save();
    }

    /**
     * The user this code belongs to, or null for a wrong code. Throws a
     * validation error on the code field while code login is paused.
     *
     * @throws ValidationException
     */
    public function attempt(string $input, string $ip): ?User
    {
        $limiter = new GuessLimiter($this->limits($ip));
        $refused = $limiter->begin();

        if ($refused !== null) {
            $this->refuse($refused, $limiter->scope($refused));
        }

        $code = preg_replace('/\D/', '', $input) ?? '';

        try {
            $user = strlen($code) === self::LENGTH
                ? User::query()->where('login_code_hash', $this->hash($code))->first()
                : null;
        } catch (Throwable $exception) {
            $limiter->refund();

            throw $exception;
        }

        if ($user !== null) {
            $limiter->refund();

            return $user;
        }

        foreach ($limiter->failed() as $key) {
            Log::warning('Login code: too many wrong codes across all addresses, code login is paused.', [
                'limit' => $key,
            ]);
        }

        return null;
    }

    /** @throws ValidationException */
    private function refuse(string $key, string $scope): never
    {
        throw ValidationException::withMessages([
            'code' => $scope === GuessLimiter::ALL
                ? __('Code login is paused for a while after too many wrong codes. Log in with your email and password.')
                : __('Too many wrong codes. Try again in :minutes min, or log in with your email and password.', [
                    'minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60)),
                ]),
        ]);
    }

    /**
     * @return array<string, array{int, int, string}> limiter key => [max wrong codes, window in seconds, scope]
     */
    private function limits(string $ip): array
    {
        return [
            'login-code-fail-minute:'.$ip => [self::FAILS_PER_MINUTE, 60, GuessLimiter::ADDRESS],
            'login-code-fail-hour:'.$ip => [self::FAILS_PER_HOUR, 3600, GuessLimiter::ADDRESS],
            'login-code-fail-hour-all' => [self::FAILS_PER_HOUR_ALL, 3600, GuessLimiter::ALL],
            'login-code-fail-day-all' => [self::FAILS_PER_DAY_ALL, 86400, GuessLimiter::ALL],
        ];
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
