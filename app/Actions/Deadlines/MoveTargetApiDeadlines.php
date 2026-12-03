<?php

namespace App\Actions\Deadlines;

use App\Enums\DeadlineKind;
use App\Enums\DeadlineStatus;
use App\Models\ServiceDeadline;
use App\Support\AlgerianDate;
use App\Support\Deadlines\DefaultDeadlines;

/**
 * Google Play moved its date: the open target API deadlines follow the setting (DL-03). Each
 * keeps its own year, so next year's deadline of an app that already complied stays next
 * year; a date that would fall in the past moves to the next year.
 */
class MoveTargetApiDeadlines
{
    public function handle(): int
    {
        $today = AlgerianDate::todayString();
        $moved = 0;

        ServiceDeadline::query()
            ->where('kind', DeadlineKind::StoreTargetApi->value)
            ->where('status', DeadlineStatus::Open->value)
            ->get()
            ->each(function (ServiceDeadline $deadline) use ($today, &$moved): void {
                $on = DefaultDeadlines::targetApiDateIn($deadline->due_on->year);
                $date = $on->toDateString() < $today ? DefaultDeadlines::targetApiDateIn($deadline->due_on->year + 1)->toDateString() : $on->toDateString();

                if ($deadline->due_on->toDateString() !== $date) {
                    $deadline->update(['due_on' => $date]);
                    $moved++;
                }
            });

        return $moved;
    }
}
