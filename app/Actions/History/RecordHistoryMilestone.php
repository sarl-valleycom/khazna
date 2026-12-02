<?php

namespace App\Actions\History;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DatePrecision;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\User;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Something that happened before Khazna, or that nobody recorded at the time: "first
 * website delivered, 2020". Dated as precisely as it is known.
 */
class RecordHistoryMilestone
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    public function handle(User $actor, Client $client, string $title, ?string $description, string $date, DatePrecision $precision): ClientEvent
    {
        $day = CarbonImmutable::parse($date, 'Africa/Algiers');
        $day = match ($precision) {
            DatePrecision::Year => $day->startOfYear(),
            DatePrecision::Month => $day->startOfMonth(),
            default => $day->startOfDay(),
        };

        if ($day->gt(AlgerianDate::today())) {
            throw ValidationException::withMessages(['date' => __('A past event cannot be in the future.')]);
        }

        return DB::transaction(fn (): ClientEvent => $this->timeline->record(ClientEventType::HistoryMilestone, $client, null, [
            'title' => trim($title),
            'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
        ], occurredAt: $day, precision: $precision === DatePrecision::Exact ? DatePrecision::Day : $precision, actor: $actor)
            ?? throw new \LogicException('The event was not written.'));
    }
}
