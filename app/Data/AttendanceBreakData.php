<?php

namespace App\Data;

use App\Models\AttendanceBreak;
use App\Support\AlgerianDate;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One break of a session, as the owner reads it: when, and why the employee said they stepped away. */
#[TypeScript]
class AttendanceBreakData extends Data
{
    public function __construct(
        public string $fromLabel,
        public ?string $toLabel,
        public ?string $reason,
    ) {}

    public static function fromBreak(AttendanceBreak $break): self
    {
        $reason = trim((string) $break->reason);

        return new self(
            fromLabel: $break->started_at->setTimezone(AlgerianDate::TZ)->format('H:i'),
            toLabel: $break->ended_at?->setTimezone(AlgerianDate::TZ)->format('H:i'),
            reason: $reason === '' ? null : $reason,
        );
    }
}
