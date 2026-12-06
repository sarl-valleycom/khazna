<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class AttendancePresenceData extends Data
{
    public function __construct(
        public int $employeeId,
        public string $name,
        public string $state,
        public string $stateLabel,
        public ?string $since,
        public string $sinceLabel,
        public int $todayMinutes,
        public string $todayFormatted,
        // The open session, for the owner's "Check out at..." action.
        public ?int $sessionId = null,
        public ?string $checkedInLabel = null,
        // HH:MM the session was planned to end, when the employee has a plan.
        public ?string $plannedEndLabel = null,
        // Still checked in an hour or more after the planned end: a likely forgotten check-out.
        public bool $overdue = false,
        // Prefill for the check-out time (Y-m-d\TH:i, Algiers): the planned end once it has passed, otherwise now.
        public ?string $suggestedEndLocal = null,
        // Why the employee said they stepped away, while on a break.
        public ?string $breakReason = null,
    ) {}
}
