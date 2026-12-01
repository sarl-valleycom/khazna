<?php

namespace App\Actions\Attendance;

use App\Actions\Attendance\Concerns\LocksEmployee;
use App\Attendance\AttendanceException;
use App\Attendance\CorrectionResult;
use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceStatus;
use App\Enums\CorrectionStatus;
use App\Models\AttendanceSession;
use App\Models\AttendanceSetting;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use App\Support\AlgerianDate;
use App\Support\AuditContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An employee asks to change the times of one of their closed sessions. A
 * null start keeps the session's start (the forgotten check-out card only
 * sends an end).
 *
 * The change applies at once, when self-correction is on, in two cases:
 *  - it only takes hours away (a later start, an earlier end) from a session
 *    of the last FIX_WINDOW_DAYS days, so nobody gains anything from it. It
 *    does not count as a review: a session waiting for the owner still waits;
 *  - it fixes a forgotten check-out: the session was auto-closed and not yet
 *    reviewed, the start stays, it is inside the window, and the session
 *    stays short enough not to need review anyway. This marks it reviewed.
 * Anything else waits for the owner.
 */
class SubmitCorrection
{
    use LocksEmployee;

    /** How far back an employee can change a session's times without the owner. */
    public const FIX_WINDOW_DAYS = 7;

    public function handle(
        Employee $employee,
        AttendanceSession $session,
        ?CarbonImmutable $proposedStart,
        CarbonImmutable $proposedEnd,
        ?string $note = null,
        ?CarbonImmutable $now = null,
    ): CorrectionResult {
        $now = ($now ?? AlgerianDate::now())->utc();
        $proposedStart = $proposedStart?->utc();
        $proposedEnd = $proposedEnd->utc();

        return DB::transaction(function () use ($employee, $session, $proposedStart, $proposedEnd, $note, $now): CorrectionResult {
            $lockedEmployee = $this->lockEmployee($employee->id);

            $locked = AttendanceSession::query()
                ->whereKey($session->id)
                ->where('employee_id', $lockedEmployee->id)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw AttendanceException::sessionNotFound();
            }

            if ($locked->ended_at === null) {
                throw AttendanceException::notClosed();
            }

            $start = $proposedStart ?? $locked->started_at;

            if ($proposedEnd->lte($start) || $proposedEnd->gt($now)) {
                throw AttendanceException::invalidEndTime();
            }

            if (AttendanceSession::query()
                ->where('employee_id', $lockedEmployee->id)
                ->whereKeyNot($locked->id)
                ->overlapping($start, $proposedEnd)
                ->exists()) {
                throw AttendanceException::overlapsAnotherSession();
            }

            $settings = AttendanceSetting::current();
            $startMoved = ! $start->equalTo($locked->started_at);
            $endMoved = ! $proposedEnd->equalTo($locked->ended_at);

            $shortensRecentSession = ($startMoved || $endMoved)
                && ! $start->lt($locked->started_at)
                && ! $proposedEnd->gt($locked->ended_at)
                && $locked->started_at->gte($now->subDays(self::FIX_WINDOW_DAYS));

            // A self-approval flips review_status, so it cannot be repeated
            // to push the end forward.
            $fixesForgottenCheckOut = ! $startMoved
                && $locked->status === AttendanceStatus::AutoClosed
                && $locked->review_status === AttendanceReviewStatus::NeedsReview
                && $now->lte($locked->ended_at->addHours($settings->self_correction_hours))
                && $proposedEnd->getTimestamp() - $start->getTimestamp() <= AttendanceSession::LONG_SESSION_SECONDS;

            $selfApproved = $settings->self_correction_enabled && ($shortensRecentSession || $fixesForgottenCheckOut);

            $request = CorrectionRequest::query()->firstOrNew([
                'session_id' => $locked->id,
                'status' => CorrectionStatus::Pending,
            ]);

            $request->fill([
                'employee_id' => $lockedEmployee->id,
                'proposed_started_at' => $startMoved ? $start : null,
                'proposed_ended_at' => $proposedEnd,
                'note' => $note === null ? null : mb_substr(trim($note), 0, 2000),
                'status' => $selfApproved ? CorrectionStatus::Approved : CorrectionStatus::Pending,
                'decided_at' => $selfApproved ? $now : null,
            ])->save();

            if ($selfApproved) {
                app(AuditContext::class)->withReason(__('Corrected by the employee.'), fn () => $locked->update([
                    'started_at' => $start,
                    'ended_at' => $proposedEnd,
                    // Only the forgotten check-out rule, with its window and
                    // length limit, settles a session waiting for review.
                    'review_status' => $fixesForgottenCheckOut
                        ? AttendanceReviewStatus::Approved
                        : $locked->review_status,
                ]));
            }

            return new CorrectionResult($selfApproved, $request->refresh());
        });
    }
}
