<?php

namespace App\Console\Commands;

use App\Actions\Notifications\CollectDailyNotifications;
use App\Actions\Notifications\SendDigests;
use Illuminate\Console\Command;

/** The morning run: today's notifications from dates, then each person's digest email. */
class NotificationsDigestCommand extends Command
{
    protected $signature = 'notifications:digest {--no-mail : Collect the notifications without sending emails}';

    protected $description = 'Send the notifications that come from dates, then the daily digest emails';

    public function handle(CollectDailyNotifications $collect, SendDigests $digests): int
    {
        foreach ($collect->handle() as $type => $count) {
            $this->line("{$type}: {$count}");
        }

        if (! $this->option('no-mail')) {
            $this->info('Digests sent: '.$digests->handle().'.');
        }

        return self::SUCCESS;
    }
}
