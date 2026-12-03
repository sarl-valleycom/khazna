<?php

namespace App\Console\Commands;

use App\Actions\Deadlines\RefreshDeadlines;
use Illuminate\Console\Command;

class DeadlinesRefreshCommand extends Command
{
    protected $signature = 'deadlines:refresh';

    protected $description = 'Mark passed deadlines missed, add Google Play target API deadlines, announce the ones coming up';

    public function handle(RefreshDeadlines $refresh): int
    {
        $result = $refresh->handle();

        $this->info("Missed: {$result['missed']}. Created: {$result['created']}. Notified: {$result['notified']}.");

        return self::SUCCESS;
    }
}
