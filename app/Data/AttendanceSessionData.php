<?php

namespace App\Data;

use App\Attendance\WorkedTime;
use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceBreak;
use App\Models\AttendanceSession;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class AttendanceSessionData extends Data
{
    public function __construct(
        public int $id,
        public int $employeeId,
        public string $employeeName,
        public string $startedAt,
        public ?string $endedAt,
        public string $startedAtLocal,
        public ?string $endedAtLocal,
        public AttendanceStatus $status,
        public string $statusLabel,
        public AttendanceReviewStatus $reviewStatus,
        public string $reviewLabel,
        public AttendanceSource $source,
        public string $sourceLabel,
        public int $workedMinutes,
        public string $workedFormatted,
        public ?string $report,
        public ?string $blockers,
        public bool $isOpen,
        /** @var list<AttendanceBreakData> */
        public array $breaks = [],
    ) {}

    /**
     * @param  int|null  $workedMinutes  Pass the minutes when the caller has already worked them out (for a whole
     *                                   list, or an export), so the paid break allowance is not looked up per row.
     */
    public static function fromSession(AttendanceSession $session, ?CarbonImmutable $now = null, ?int $workedMinutes = null): self
    {
        $session->loadMissing(['employee', 'breaks']);

        $employee = $session->employee;
        $employeeName = $employee->name ?? __('Deleted employee');

        // The paid break allowance counts for this session's day, like the daily totals.
        $workedMinutes ??= WorkedTime::minutesForSessions([$session], $now);

        return new self(
            id: $session->id,
            employeeId: $session->employee_id,
            employeeName: $employeeName,
            startedAt: $session->started_at->toIso8601String(),
            endedAt: $session->ended_at?->toIso8601String(),
            startedAtLocal: $session->started_at->setTimezone(AlgerianDate::TZ)->format('Y-m-d\TH:i'),
            endedAtLocal: $session->ended_at?->setTimezone(AlgerianDate::TZ)->format('Y-m-d\TH:i'),
            status: $session->status,
            statusLabel: $session->status->label(),
            reviewStatus: $session->review_status,
            reviewLabel: $session->review_status->label(),
            source: $session->source,
            sourceLabel: $session->source->label(),
            workedMinutes: $workedMinutes,
            workedFormatted: WorkedTime::format($workedMinutes),
            report: $session->report,
            blockers: $session->blockers,
            isOpen: $session->isOpen(),
            breaks: array_values($session->breaks
                ->sortBy('started_at')
                ->map(fn (AttendanceBreak $break): AttendanceBreakData => AttendanceBreakData::fromBreak($break))
                ->all()),
        );
    }
}
