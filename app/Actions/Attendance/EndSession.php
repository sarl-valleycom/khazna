<?php

namespace App\Actions\Attendance;

use App\Actions\Attendance\Concerns\LocksEmployee;
use App\Attendance\AttendanceException;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\AuditContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Closes the employee's open session, now or at an earlier moment they give
 * ("I stopped at 17:00"), or by the owner for someone still marked as working.
 * An earlier end only takes hours away, so it applies at once; the reason
 * lands in the audit row.
 */
class EndSession
{
    use LocksEmployee;

    public function handle(
        Employee $employee,
        ?CarbonImmutable $at = null,
        ?User $closedBy = null,
        ?string $reason = null,
        ?int $sessionId = null,
    ): AttendanceSession {
        $now = AlgerianDate::now()->utc();
        $end = ($at ?? $now)->utc();

        return DB::transaction(function () use ($employee, $end, $now, $closedBy, $reason, $sessionId): AttendanceSession {
            $locked = $this->lockEmployee($employee->id);

            // With a session id (the owner's presence page), only that session
            // is closed: if it was closed meanwhile, nothing else is touched.
            $session = AttendanceSession::query()
                ->where('employee_id', $locked->id)
                ->when($sessionId !== null, fn ($query) => $query->whereKey($sessionId))
                ->open()
                ->lockForUpdate()
                ->first();

            if ($session === null) {
                throw AttendanceException::noOpenSession();
            }

            // Equal is allowed: a check-in and check-out in the same second.
            if ($end->lt($session->started_at) || $end->gt($now)) {
                throw AttendanceException::invalidEndTime();
            }

            // A break still open ends with the session, never before it began.
            $session->breaks()
                ->open()
                ->lockForUpdate()
                ->get()
                ->each(fn ($break) => $break->update([
                    'ended_at' => $end->lt($break->started_at) ? $break->started_at : $end,
                ]));

            app(AuditContext::class)->withReason($reason, fn () => $session->update([
                'ended_at' => $end,
                'status' => AttendanceStatus::Closed,
                'closed_by' => $closedBy?->id,
            ]));

            return $session->refresh()->load('breaks');
        });
    }
}
