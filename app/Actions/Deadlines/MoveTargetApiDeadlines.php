<?php

namespace App\Actions\Deadlines;

use App\Enums\DeadlineKind;
use App\Enums\DeadlineStatus;
use App\Models\ServiceDeadline;
use App\Support\Deadlines\DefaultDeadlines;

/** Google Play moved its date: the open target API deadlines follow the setting (DL-03). */
class MoveTargetApiDeadlines
{
    public function handle(): int
    {
        $date = DefaultDeadlines::targetApiDate()->toDateString();
        $moved = 0;

        ServiceDeadline::query()
            ->where('kind', DeadlineKind::StoreTargetApi->value)
            ->where('status', DeadlineStatus::Open->value)
            ->get()
            ->each(function (ServiceDeadline $deadline) use ($date, &$moved): void {
                if ($deadline->due_on->toDateString() !== $date) {
                    $deadline->update(['due_on' => $date]);
                    $moved++;
                }
            });

        return $moved;
    }
}
