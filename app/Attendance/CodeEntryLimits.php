<?php

namespace App\Attendance;

use App\Enums\Capability;
use App\Enums\NotificationType;
use App\Support\AlgerianDate;
use App\Support\GuessLimiter;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * How many wrong attendance codes the work page takes. Codes are 4 digits
 * (about 10,000), the same as the login code, so the limits are the same.
 *
 * They slow guessing, they do not stop it: every employee's code opens a
 * door, so with 30 employees, 100 guesses a day find one about 1 day in 4,
 * close to what 6-digit codes with the old limits allowed.
 *
 * A site-wide limit pauses code entry for everyone, right codes included.
 * The owner is told at once and can resume it from the presence page.
 */
final class CodeEntryLimits
{
    /** Wrong codes allowed from one address, then a pause for that address. */
    public const FAILS_PER_MINUTE = 5;

    public const FAILS_PER_HOUR = 20;

    /** Wrong codes allowed across every address, then code entry pauses for everyone. */
    public const FAILS_PER_HOUR_ALL = 30;

    public const FAILS_PER_DAY_ALL = 100;

    private const HOUR_ALL = 'work-fail-all';

    private const DAY_ALL = 'work-fail-day-all';

    public function __construct(private readonly Notifier $notifier) {}

    public function limiter(string $ip): GuessLimiter
    {
        return new GuessLimiter([
            'work-fail-minute:'.$ip => [self::FAILS_PER_MINUTE, 60, GuessLimiter::ADDRESS],
            'work-fail-hour:'.$ip => [self::FAILS_PER_HOUR, 3600, GuessLimiter::ADDRESS],
            self::HOUR_ALL => [self::FAILS_PER_HOUR_ALL, 3600, GuessLimiter::ALL],
            self::DAY_ALL => [self::FAILS_PER_DAY_ALL, 86400, GuessLimiter::ALL],
        ]);
    }

    /** When code entry opens again for everyone, or null when it is not paused. */
    public function pausedUntil(): ?CarbonImmutable
    {
        $seconds = 0;

        foreach ([self::HOUR_ALL => self::FAILS_PER_HOUR_ALL, self::DAY_ALL => self::FAILS_PER_DAY_ALL] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = max($seconds, RateLimiter::availableIn($key));
            }
        }

        return $seconds === 0 ? null : AlgerianDate::now()->addSeconds($seconds);
    }

    /** The owner lets everyone enter their code again. Limits per address stay. */
    public function resume(): void
    {
        RateLimiter::clear(self::HOUR_ALL);
        RateLimiter::clear(self::DAY_ALL);
    }

    /**
     * A wrong code just reached a site-wide limit: from now on nobody can
     * enter a code. Logged, and every owner is told so they can resume it.
     *
     * @param  list<string>  $limits
     */
    public function reportPause(array $limits): void
    {
        if ($limits === []) {
            return;
        }

        Log::warning('Attendance page: too many wrong codes across all addresses, code entry is paused.', [
            'limits' => $limits,
        ]);

        $until = $this->pausedUntil();
        $now = AlgerianDate::now();

        $this->notifier->send(
            $this->notifier->withCapability(Capability::TeamManage),
            NotificationType::CheckInPaused,
            'check-in-paused:'.$now->getTimestamp(),
            route('attendance.presence.index', [], false),
            __('Check-in is paused after too many wrong codes'),
            __('Nobody can enter their attendance code until :time, unless you resume it on the "Who is working" page.', [
                'time' => ($until ?? $now)->setTimezone(AlgerianDate::TZ)->format('H:i'),
            ]),
        );
    }
}
