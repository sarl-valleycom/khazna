<?php

namespace App\Console\Commands;

use App\Actions\Monitors\RunDueMonitors;
use Illuminate\Console\Command;

class MonitorsRunCommand extends Command
{
    protected $signature = 'monitors:run';

    protected $description = 'Run the monitors whose interval has passed (at most 20, one per host)';

    public function handle(RunDueMonitors $run): int
    {
        $this->info('Checks run: '.$run->handle().'.');

        return self::SUCCESS;
    }
}
