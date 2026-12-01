<?php

namespace App\Data;

use App\Attendance\WorkedTime;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceSession;
use App\Support\AlgerianDate;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class WorkSessionData extends Data
{
    public function __construct(
        public int $id,
        public string $dateLabel,
        public string $startLabel,
        public ?string $endLabel,
        public int $workedMinutes,
        public string $workedFormatted,
        public bool $autoClosed,
        public ?string $report,
        public ?string $blockers,
        public bool $canFix,
        public bool $fixPending,
    ) {}

    /**
     * @param  bool  $canFix  the employee can ask to change this session's times
     * @param  bool  $fixPending  a change the employee asked for waits for the owner
     */
    public static function fromSession(AttendanceSession $session, int $minutes, bool $canFix = false, bool $fixPending = false): self
    {
        $start = $session->started_at->setTimezone(AlgerianDate::TZ);

        return new self(
            id: $session->id,
            dateLabel: $start->format('D d M'),
            startLabel: $start->format('H:i'),
            endLabel: $session->ended_at?->setTimezone(AlgerianDate::TZ)->format('H:i'),
            workedMinutes: $minutes,
            workedFormatted: WorkedTime::format($minutes),
            autoClosed: $session->status === AttendanceStatus::AutoClosed,
            report: $session->report,
            blockers: $session->blockers,
            canFix: $canFix,
            fixPending: $fixPending,
        );
    }
}
