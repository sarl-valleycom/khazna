<?php

namespace App\Console\Commands;

use App\Actions\Clients\RefreshClientLifecycle;
use App\Models\Client;
use Illuminate\Console\Command;

/** A nightly safety net: every change already refreshes its client, this catches anything missed. */
class RefreshClientLifecycleCommand extends Command
{
    protected $signature = 'clients:refresh-lifecycle';

    protected $description = 'Recompute whether each client is a prospect, active or former';

    public function handle(RefreshClientLifecycle $refresh): int
    {
        $changed = 0;

        Client::query()->lazyById(200)->each(function (Client $client) use ($refresh, &$changed): void {
            $before = $client->lifecycle;

            if ($refresh->handle($client) !== $before) {
                $changed++;
            }
        });

        $this->info("Clients whose status changed: {$changed}.");

        return self::SUCCESS;
    }
}
