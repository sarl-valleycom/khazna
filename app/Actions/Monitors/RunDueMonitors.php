<?php

namespace App\Actions\Monitors;

use App\Models\Monitor;
use App\Support\AlgerianDate;

/**
 * The dispatcher (MON-04): the monitors whose interval has passed, longest waiting first, at
 * most 20 a run and one per host, run one after the other within the minute.
 */
class RunDueMonitors
{
    public const MAX_PER_RUN = 20;

    public function __construct(private readonly RunMonitor $run) {}

    /** @return int How many checks ran. */
    public function handle(int $max = self::MAX_PER_RUN, int $budgetSeconds = 50): int
    {
        $now = AlgerianDate::now();
        $started = microtime(true);
        $hosts = [];
        $ran = 0;

        // Only the due ones, chosen in SQL, so slow monitors never crowd out frequent ones.
        $candidates = Monitor::query()
            ->active()
            ->where(fn ($query) => $query->whereNull('next_check_at')->orWhere('next_check_at', '<=', $now->utc()))
            ->orderByRaw('next_check_at IS NULL DESC')
            ->orderBy('next_check_at')
            ->orderBy('id')
            ->limit($max * 10)
            ->get();

        foreach ($candidates as $monitor) {
            if ($ran >= $max || microtime(true) - $started > $budgetSeconds) {
                break;
            }

            if (isset($hosts[$monitor->host()])) {
                continue;
            }

            $hosts[$monitor->host()] = true;
            $this->run->handle($monitor);
            $ran++;
        }

        return $ran;
    }
}
