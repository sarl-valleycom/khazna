<?php

namespace App\Actions\Attendance;

use App\Actions\Attendance\Concerns\LocksEmployee;
use App\Attendance\AttendanceException;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceBreak;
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
 * The employee can also add breaks they forgot to start ("lunch 12:30 to
 * 13:15"). An earlier end or an extra break only takes hours away, so both
 * apply at once; the reason lands in the audit row.
 */
class EndSession
{
    use LocksEmployee;

    /**
     * @param  list<array{started_at: CarbonImmutable, ended_at: CarbonImmutable, reason: string}>  $forgottenBreaks
     */
    public function handle(
        Employee $employee,
        ?CarbonImmutable $at = null,
        ?User $closedBy = null,
        ?string $reason = null,
        ?int $sessionId = null,
        array $forgottenBreaks = [],
    ): AttendanceSession {
        $now = AlgerianDate::now()->utc();
        $end = ($at ?? $now)->utc();

        return DB::transaction(function () use ($employee, $end, $now, $closedBy, $reason, $sessionId, $forgottenBreaks): AttendanceSession {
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

            $this->addForgottenBreaks($session, $end, $forgottenBreaks);

            app(AuditContext::class)->withReason($reason, fn () => $session->update([
                'ended_at' => $end,
                'status' => AttendanceStatus::Closed,
                'closed_by' => $closedBy?->id,
            ]));

            return $session->refresh()->load('breaks');
        });
    }

    /**
     * Each break must sit inside the session and overlap no other break,
     * those already recorded included. Touching ends (12:00 to 13:00, then
     * 13:00 to 13:30) are fine.
     *
     * @param  list<array{started_at: CarbonImmutable, ended_at: CarbonImmutable, reason: string}>  $breaks
     */
    private function addForgottenBreaks(AttendanceSession $session, CarbonImmutable $end, array $breaks): void
    {
        if ($breaks === []) {
            return;
        }

        $taken = $session->breaks()
            ->get(['started_at', 'ended_at'])
            ->map(fn (AttendanceBreak $break): array => [$break->started_at, $break->ended_at ?? $end])
            ->all();

        foreach ($breaks as $break) {
            $from = $break['started_at']->utc();
            $to = $break['ended_at']->utc();
            $why = trim($break['reason']);

            if ($why === '') {
                throw AttendanceException::reasonRequired();
            }

            if ($from->lt($session->started_at) || $to->gt($end) || $to->lte($from)) {
                throw AttendanceException::breakOutsideSession($session->started_at, $end);
            }

            foreach ($taken as [$takenFrom, $takenTo]) {
                if ($from->lt($takenTo) && $to->gt($takenFrom)) {
                    throw AttendanceException::breaksOverlap($from);
                }
            }

            AttendanceBreak::query()->create([
                'session_id' => $session->id,
                'started_at' => $from,
                'ended_at' => $to,
                'reason' => mb_substr($why, 0, 500),
                'paid' => false,
            ]);

            $taken[] = [$from, $to];
        }
    }
}
