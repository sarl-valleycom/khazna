<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class WorkDashboardData extends Data
{
    /**
     * @param  string  $state  offline, working or away
     * @param  list<WorkSessionData>  $recent
     * @param  array{id: int, label: string, endTime: string}|null  $correction  an auto-closed session the employee can fix
     * @param  array{id: int, label: string}|null  $reportPrompt  a finished session still without a report
     * @param  string|null  $plannedEndLabel  HH:MM the open session was planned to end, when there is a plan
     * @param  string|null  $askStopTimeAfter  from this moment, checking out first asks when the employee really stopped
     * @param  int  $fixWindowDays  how far back a session can be fixed from the page
     * @param  bool  $selfCorrectionEnabled  a shorter session is saved at once only when this is on
     */
    public function __construct(
        public string $name,
        public string $state,
        public string $serverNow,
        public ?string $sessionStartedAt,
        public ?string $breakStartedAt,
        public int $todayWorkedMinutes,
        public WorkHoursPeriodData $today,
        public WorkHoursPeriodData $week,
        public WorkHoursPeriodData $month,
        public array $recent,
        public ?array $correction,
        public ?array $reportPrompt,
        public ?string $plannedEndLabel,
        public ?string $askStopTimeAfter,
        public int $fixWindowDays,
        public bool $selfCorrectionEnabled,
    ) {}
}
