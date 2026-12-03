<?php

namespace App\Console\Commands;

use App\Actions\Credentials\NotifyRotationsDue;
use Illuminate\Console\Command;

class VaultRotationDueCommand extends Command
{
    protected $signature = 'vault:rotation-due';

    protected $description = 'Notify vault users of credentials whose secret is due to be changed';

    public function handle(NotifyRotationsDue $notify): int
    {
        $result = $notify->handle();

        $this->info("Due: {$result['due']}. Notified: {$result['notified']}.");

        return self::SUCCESS;
    }
}
