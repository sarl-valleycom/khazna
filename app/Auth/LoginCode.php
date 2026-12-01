<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;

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
 * everyone until the window ends; email and password still work. Each try is
 * counted before the code is looked up, so many tries sent at once cannot slip
 * past a limit; a right code takes its count back.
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
            $code = str_pad((string) random_int(0, (10 ** self::LENGTH) - 1), self::LENGTH, '0', STR_PAD_LEFT);
            $hash = $this->hash($code);

            if (self::isTooEasy($code) || User::query()->where('login_code_hash', $hash)->exists()) {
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
        $limits = $this->limits($ip);

        // A paused try is refused before it is counted, so knocking on a
        // closed door does not add to the site-wide count.
        foreach ($limits as $key => [$max, , $scope]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $this->refuse($key, $scope);
            }
        }

        // Count this try before looking the code up; tries sent at the same
        // moment can then go over a limit by a little but never get through.
        foreach ($limits as $key => [$max, $seconds, $scope]) {
            if (RateLimiter::increment($key, $seconds) > $max) {
                $this->refuse($key, $scope);
            }
        }

        $code = preg_replace('/\D/', '', $input) ?? '';
        $user = strlen($code) === self::LENGTH
            ? User::query()->where('login_code_hash', $this->hash($code))->first()
            : null;

        if ($user !== null) {
            // Right codes never count against anyone.
            foreach ($limits as $key => [, $seconds]) {
                RateLimiter::decrement($key, $seconds);
            }

            return $user;
        }

        foreach ($limits as $key => [$max, , $scope]) {
            if ($scope === 'all' && RateLimiter::attempts($key) === $max) {
                Log::warning('Login code: too many wrong codes across all addresses, code login is paused.', [
                    'limit' => $key,
                ]);
            }
        }

        return null;
    }

    /** @throws ValidationException */
    private function refuse(string $key, string $scope): never
    {
        throw ValidationException::withMessages([
            'code' => $scope === 'all'
                ? __('Code login is paused for a while after too many wrong codes. Log in with your email and password.')
                : __('Too many wrong codes. Try again in :minutes min, or log in with your email and password.', [
                    'minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60)),
                ]),
        ]);
    }

    /** Whether the code is too easy to guess: one digit repeated, or a straight run like 1234 or 9876. */
    public static function isTooEasy(string $code): bool
    {
        if (count(array_unique(str_split($code))) === 1) {
            return true;
        }

        return str_contains('0123456789', $code) || str_contains('9876543210', $code);
    }

    /**
     * @return array<string, array{int, int, string}> limiter key => [max wrong codes, window in seconds, scope]
     */
    private function limits(string $ip): array
    {
        return [
            'login-code-fail-minute:'.$ip => [self::FAILS_PER_MINUTE, 60, 'address'],
            'login-code-fail-hour:'.$ip => [self::FAILS_PER_HOUR, 3600, 'address'],
            'login-code-fail-hour-all' => [self::FAILS_PER_HOUR_ALL, 3600, 'all'],
            'login-code-fail-day-all' => [self::FAILS_PER_DAY_ALL, 86400, 'all'],
        ];
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
