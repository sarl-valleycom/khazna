<?php

namespace App\Console\Commands;

use App\Actions\Services\ApplyScheduledEnds;
use Illuminate\Console\Command;

class ServicesApplyScheduledEndsCommand extends Command
{
    protected $signature = 'services:apply-scheduled-ends';

    protected $description = 'End the services whose scheduled end date has come (declined renewals)';

    public function handle(ApplyScheduledEnds $apply): int
    {
        $result = $apply->handle();

        $this->info("Services ended: {$result['ended']}. Kept because a contract bills them again: {$result['kept']}.");

        foreach ($result['failed'] as $problem) {
            $this->warn($problem);
        }

        return self::SUCCESS;
    }
}
