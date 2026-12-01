<?php

namespace App\Attendance;

use App\Models\Employee;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;

/**
 * When a session that started at a given moment was planned to end: the
 * employee's scheduled end on that day (the next day for a night schedule),
 * otherwise the start plus their expected daily hours.
 */
final class PlannedEnd
{
    /**
     * Still checked in this long after the planned end looks like a forgotten
     * check-out: the employee page asks when they really stopped, and the
     * owner's presence page flags the row.
     */
    public const OVERDUE_AFTER_MINUTES = 60;

    public static function for(Employee $employee, CarbonImmutable $startedAt): CarbonImmutable
    {
        $startedLocal = $startedAt->setTimezone(AlgerianDate::TZ);

        if ($employee->schedule_end !== null) {
            $endLocal = $startedLocal->setTimeFromTimeString($employee->schedule_end);

            // A night schedule (22:00 to 06:00) ends the next morning, unless
            // the check-in was already after midnight.
            if ($employee->schedule_start !== null
                && $employee->schedule_end <= $employee->schedule_start
                && $endLocal->lte($startedLocal)) {
                $endLocal = $endLocal->addDay();
            }
        } else {
            $endLocal = $startedLocal->addMinutes(max(1, $employee->expected_minutes_per_day));
        }

        return $endLocal->utc();
    }

    /**
     * The planned end, or null when the employee has neither a schedule nor
     * expected hours, or when the session started after its planned end (an
     * extra session in the evening has no plan to compare with).
     */
    public static function meaningful(Employee $employee, CarbonImmutable $startedAt): ?CarbonImmutable
    {
        if ($employee->schedule_end === null && $employee->expected_minutes_per_day <= 0) {
            return null;
        }

        $end = self::for($employee, $startedAt);

        return $end->gt($startedAt) ? $end : null;
    }
}
