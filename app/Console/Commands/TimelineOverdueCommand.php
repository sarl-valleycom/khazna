<?php

namespace App\Console\Commands;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DatePrecision;
use App\Enums\Direction;
use App\Enums\DueStatus;
use App\Models\Due;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Tells each client's timeline the day a due became overdue. Once per due, however often it runs. */
class TimelineOverdueCommand extends Command
{
    protected $signature = 'timeline:overdue';

    protected $description = 'Write a "due overdue" event for each client due that passed its date unpaid';

    public function handle(TimelineWriter $timeline): int
    {
        $today = AlgerianDate::todayString();
        $written = 0;

        Due::query()
            ->whereNotNull('client_id')
            ->where('direction', Direction::In->value)
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->whereNotNull('due_on')
            ->whereDate('due_on', '<', $today)
            ->lazyById(200)
            ->each(function (Due $due) use ($timeline, &$written): void {
                DB::transaction(function () use ($timeline, $due, &$written): void {
                    // Overdue from the day after its date.
                    $event = $timeline->record(ClientEventType::DueOverdue, $due->client_id, $due, [
                        'due_on' => $due->due_on?->toDateString(),
                        'remaining_cents' => $due->remainingCents(),
                    ], occurredAt: CarbonImmutable::parse((string) $due->due_on?->toDateString(), 'Africa/Algiers')->addDay(), precision: DatePrecision::Day, dedupeKey: 'overdue:due:'.$due->id);

                    if ($event?->wasRecentlyCreated === true) {
                        $written++;
                    }
                });
            });

        $this->info("Overdue events written: {$written}.");

        return self::SUCCESS;
    }
}
