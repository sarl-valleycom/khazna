<?php

namespace App\Console\Commands;

use App\Models\MonitorResult;
use Illuminate\Console\Command;

/** Monitor results older than 90 days go (MON-06); status changes live on in the timeline. */
class MonitorsPruneCommand extends Command
{
    public const KEEP_DAYS = 90;

    protected $signature = 'monitors:prune';

    protected $description = 'Delete monitor results older than 90 days';

    public function handle(): int
    {
        $deleted = 0;

        do {
            $batch = MonitorResult::query()->where('checked_at', '<', now()->subDays(self::KEEP_DAYS))->limit(5000)->delete();
            $deleted += $batch;
        } while ($batch > 0);

        $this->info("Results deleted: {$deleted}.");

        return self::SUCCESS;
    }
}
