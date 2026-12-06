<?php

namespace App\Http\Controllers\Attendance;

use App\Attendance\CodeEntryLimits;
use App\Attendance\PlannedEnd;
use App\Attendance\WorkedTime;
use App\Data\AttendancePresenceData;
use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Support\AlgerianDate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendancePresenceController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $this->authorize('viewAny', AttendanceSession::class);

        $settings = AttendanceSetting::current();
        $openSessions = AttendanceSession::query()
            ->open()
            ->with('breaks')
            ->get()
            ->keyBy('employee_id');

        $employees = Employee::query()
            ->where('status', EmployeeStatus::Active)
            ->orderBy('name')
            ->get();

        $todayMinutes = WorkedTime::todayMinutesForEmployees(
            $employees->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            null,
            $settings->paid_break_minutes,
        );

        $now = AlgerianDate::now()->utc();

        $rows = $employees
            ->map(function (Employee $employee) use ($openSessions, $todayMinutes, $now): AttendancePresenceData {
                $session = $openSessions->get($employee->id);
                $break = $session?->breaks->first(fn ($break): bool => $break->ended_at === null);

                $state = match (true) {
                    $session === null => 'offline',
                    $break !== null => 'away',
                    default => 'working',
                };

                $since = null;

                if ($break !== null) {
                    $since = $break->started_at;
                } elseif ($session !== null) {
                    $since = $session->started_at;
                }
                $sinceLocal = $since?->setTimezone(AlgerianDate::TZ);
                $sinceLabel = $sinceLocal === null
                    ? ''
                    : ($sinceLocal->toDateString() === AlgerianDate::todayString()
                        ? 'since '.$sinceLocal->format('H:i')
                        : 'since '.$sinceLocal->format('d M, H:i'));

                $minutes = $todayMinutes[$employee->id] ?? 0;
                $plannedEnd = $session === null ? null : PlannedEnd::meaningful($employee, $session->started_at);
                $suggestedEnd = $plannedEnd !== null && $plannedEnd->lte($now) ? $plannedEnd : $now;

                return new AttendancePresenceData(
                    employeeId: $employee->id,
                    name: $employee->name,
                    state: $state,
                    stateLabel: match ($state) {
                        'working' => 'Working',
                        'away' => 'Away',
                        default => 'Offline',
                    },
                    since: $since?->toIso8601String(),
                    sinceLabel: $sinceLabel,
                    todayMinutes: $minutes,
                    todayFormatted: WorkedTime::format($minutes),
                    sessionId: $session?->id,
                    checkedInLabel: $session?->started_at->setTimezone(AlgerianDate::TZ)->format('D d M, H:i'),
                    plannedEndLabel: $plannedEnd?->setTimezone(AlgerianDate::TZ)->format('H:i'),
                    overdue: $plannedEnd !== null
                        && $now->gte($plannedEnd->addMinutes(PlannedEnd::OVERDUE_AFTER_MINUTES)),
                    suggestedEndLocal: $session === null ? null : $suggestedEnd->setTimezone(AlgerianDate::TZ)->format('Y-m-d\TH:i'),
                    breakReason: $break === null || trim((string) $break->reason) === '' ? null : trim((string) $break->reason),
                );
            })
            ->sortBy(fn (AttendancePresenceData $row): string => sprintf(
                '%d-%s',
                ['working' => 0, 'away' => 1, 'offline' => 2][$row->state] ?? 3,
                $row->name,
            ))
            ->values();

        $pausedUntil = app(CodeEntryLimits::class)->pausedUntil();

        return Inertia::render('attendance/Presence', [
            'presence' => $rows->all(),
            // Too many wrong codes paused check-in for everyone: until when (HH:MM), for the banner.
            'codeEntryPausedUntil' => $pausedUntil?->setTimezone(AlgerianDate::TZ)->format('H:i'),
        ]);
    }
}
