<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits wrong guesses at a short code, per address and across the whole
 * site. Shared by the login code and the attendance page, so a fix here
 * covers both.
 *
 * Each try is counted before the code is looked up, so tries sent at the
 * same moment can never slip past a limit. Only wrong codes keep their
 * count: a right code, and a try refused at a limit, give it back.
 */
final class GuessLimiter
{
    /** A limit for one address. */
    public const ADDRESS = 'address';

    /** A limit across every address: reaching it pauses code entry for everyone. */
    public const ALL = 'all';

    /** @var array<string, int> limiter key => its count after this try */
    private array $counted = [];

    /**
     * @param  array<string, array{int, int, string}>  $limits  limiter key => [max wrong codes, window in seconds, scope]
     */
    public function __construct(private readonly array $limits) {}

    /**
     * Counts this try. Returns the key of the limit that refuses it (the try
     * then counts for nothing), or null when the code may be looked up.
     */
    public function begin(): ?string
    {
        // A paused try is refused before it is counted, so knocking on a
        // closed door does not add to the site-wide count.
        foreach ($this->limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return $key;
            }
        }

        foreach ($this->limits as $key => [$max, $seconds]) {
            $this->counted[$key] = RateLimiter::increment($key, $seconds);

            // Another try got the last place first.
            if ($this->counted[$key] > $max) {
                $this->refund();

                return $key;
            }
        }

        return null;
    }

    /** The code was right, or could not be checked: this try does not count. */
    public function refund(): void
    {
        foreach (array_keys($this->counted) as $key) {
            // A window that ended meanwhile is not given a head start.
            if ((int) RateLimiter::attempts($key) > 0) {
                RateLimiter::decrement($key, $this->limits[$key][1]);
            }
        }

        $this->counted = [];
    }

    /**
     * The code was wrong and keeps its count. Returns the site-wide limits
     * this very try reached, so the pause is reported once, when it starts.
     *
     * @return list<string>
     */
    public function failed(): array
    {
        $reached = [];

        foreach ($this->counted as $key => $count) {
            [$max, , $scope] = $this->limits[$key];

            if ($scope === self::ALL && $count === $max) {
                $reached[] = $key;
            }
        }

        $this->counted = [];

        return $reached;
    }

    public function scope(string $key): string
    {
        return $this->limits[$key][2];
    }
}
