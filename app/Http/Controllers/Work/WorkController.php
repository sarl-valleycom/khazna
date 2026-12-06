<?php

namespace App\Http\Controllers\Work;

use App\Actions\Attendance\EndBreak;
use App\Actions\Attendance\EndSession;
use App\Actions\Attendance\SaveSessionReport;
use App\Actions\Attendance\StartBreak;
use App\Actions\Attendance\StartSession;
use App\Actions\Attendance\SubmitCorrection;
use App\Attendance\AttendanceCode;
use App\Attendance\AttendanceException;
use App\Attendance\HoursBalance;
use App\Attendance\PlannedEnd;
use App\Attendance\WorkedTime;
use App\Data\WorkDashboardData;
use App\Data\WorkHoursPeriodData;
use App\Data\WorkSessionData;
use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CorrectionStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The employee page: no login, just a personal code. After the code is
 * accepted the employee id is kept in the session for a working day, so
 * check-in and check-out are one tap. Every action goes through the same
 * Actions the owner pages use.
 */
class WorkController extends Controller
{
    private const SESSION_KEY = 'work.employee_id';

    private const EXPIRES_KEY = 'work.expires_at';

    private const FINGERPRINT_KEY = 'work.code_fingerprint';

    /**
     * Wrong codes allowed per address, then a pause. Right codes never count.
     * Codes are 4 digits (10,000 in all), so these match the login code's limits.
     */
    private const FAILS_PER_MINUTE = 5;

    private const FAILS_PER_HOUR = 20;

    /**
     * Wrong codes across every address, so a spread-out guesser still cannot
     * get through: at most 100 guesses a day, out of 10,000 codes.
     */
    private const FAILS_PER_HOUR_ALL = 30;

    private const FAILS_PER_DAY_ALL = 100;

    /** A working day, so a phone left logged in does not stay open for ever. */
    private const SESSION_HOURS = 14;

    public function show(Request $request, HoursBalance $balance): Response
    {
        $employee = $this->employee($request);

        if ($employee === null) {
            return Inertia::render('work/Enter');
        }

        return Inertia::render('work/Dashboard', [
            'dashboard' => $this->dashboard($employee, $balance),
        ]);
    }

    public function enter(Request $request, AttendanceCode $codes): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:20']]);

        $keys = $this->codeLimits((string) $request->ip());

        // A paused try is refused before it is counted, so knocking on a
        // closed door does not add to the site-wide count.
        foreach ($keys as $key => [$max, , $scope]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return $this->tooManyCodes($scope);
            }
        }

        // Count this try before looking the code up; tries sent at the same
        // moment can then go over a limit by a little but never get through.
        foreach ($keys as $key => [$max, $seconds, $scope]) {
            if (RateLimiter::increment($key, $seconds) > $max) {
                return $this->tooManyCodes($scope);
            }
        }

        $employee = $codes->find($validated['code']);

        if ($employee === null) {
            foreach ($keys as $key => [$max, , $scope]) {
                if ($scope === 'all' && RateLimiter::attempts($key) === $max) {
                    Log::warning('Attendance page: too many wrong codes across all addresses, code entry is paused.', [
                        'limit' => $key,
                    ]);
                }
            }

            return back(303)->withErrors(['code' => __('attendance.errors.invalid_code')]);
        }

        // Right codes never count, so a whole office behind one address can sign in together.
        foreach ($keys as $key => [, $seconds]) {
            RateLimiter::decrement($key, $seconds);
        }

        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $employee->id);
        $request->session()->put(self::FINGERPRINT_KEY, $codes->fingerprint($employee));
        $request->session()->put(self::EXPIRES_KEY, AlgerianDate::now()->addHours(self::SESSION_HOURS)->getTimestamp());

        return redirect()->route('work.show');
    }

    public function leave(Request $request): RedirectResponse
    {
        $request->session()->forget([self::SESSION_KEY, self::EXPIRES_KEY, self::FINGERPRINT_KEY]);
        $request->session()->regenerateToken();

        return redirect()->route('work.show');
    }

    public function checkIn(Request $request, StartSession $startSession): RedirectResponse
    {
        return $this->perform($request, function (Employee $employee) use ($startSession): string {
            $started = $startSession->handle($employee, AttendanceSource::Web);
            $at = $this->time($started->session->started_at);

            return (string) __($started->resumed ? 'attendance.replies.welcome_back' : 'attendance.replies.checked_in', ['time' => $at]);
        });
    }

    /**
     * Checks out now, or at the earlier time the employee says they stopped
     * working ("I forgot to check out at 17:00"). An earlier end only takes
     * hours away, so it needs no approval; the audit row keeps both times.
     */
    public function checkOut(Request $request, EndSession $endSession): RedirectResponse
    {
        $validated = $request->validate(['ended_at' => ['nullable', 'string', 'max:5']]);

        return $this->perform($request, function (Employee $employee) use ($endSession, $validated): string {
            $at = null;
            $reason = null;
            $sessionId = null;
            $value = $validated['ended_at'] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $open = AttendanceSession::query()
                    ->where('employee_id', $employee->id)
                    ->open()
                    ->first();

                if ($open === null) {
                    throw AttendanceException::noOpenSession();
                }

                $now = AlgerianDate::now()->utc();
                $at = $this->nextAfter($open->started_at, $value);
                // The time was worked out for this session: never apply it to another.
                $sessionId = $open->id;

                if ($at->format('Y-m-d H:i') === $now->format('Y-m-d H:i')) {
                    $at = null;
                } elseif ($at->lt($now)) {
                    $reason = (string) __('Checked out at :now and said they stopped working at :time.', [
                        'now' => $this->time($now),
                        'time' => $this->time($at),
                    ]);
                }
            }

            $session = $endSession->handle($employee, $at, null, $reason, $sessionId);
            $minutes = WorkedTime::todayMinutes($employee);

            return (string) __('attendance.replies.checked_out', [
                'time' => $this->time($session->ended_at ?? AlgerianDate::now()),
                'total' => WorkedTime::format($minutes),
            ]);
        });
    }

    public function startBreak(Request $request, StartBreak $startBreak): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->perform($request, function (Employee $employee) use ($startBreak, $validated): string {
            $break = $startBreak->handle($employee, $validated['reason'], AttendanceSource::Web);

            return (string) __('attendance.replies.break_started', ['time' => $this->time($break->started_at)]);
        });
    }

    public function endBreak(Request $request, EndBreak $endBreak): RedirectResponse
    {
        return $this->perform($request, function (Employee $employee) use ($endBreak): string {
            $break = $endBreak->handle($employee);

            return (string) __('attendance.replies.welcome_back', ['time' => $this->time($break->ended_at ?? AlgerianDate::now())]);
        });
    }

    public function report(Request $request, AttendanceSession $attendanceSession, SaveSessionReport $saveReport): RedirectResponse
    {
        $validated = $request->validate([
            'report' => ['required', 'string', 'max:2000'],
            'blockers' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->perform($request, function (Employee $employee) use ($attendanceSession, $saveReport, $validated): string {
            $session = $this->ownSession($employee, $attendanceSession);
            $saveReport->handle($session, $validated['report'], $validated['blockers'] ?? null);

            return (string) __('attendance.replies.report_saved');
        });
    }

    public function correct(Request $request, AttendanceSession $attendanceSession, SubmitCorrection $submit): RedirectResponse
    {
        $validated = $request->validate([
            'ended_at' => ['required', 'string', 'max:5'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->perform($request, function (Employee $employee) use ($attendanceSession, $submit, $validated): string {
            $session = $this->ownSession($employee, $attendanceSession);
            $proposedEnd = $this->nextAfter($session->started_at, $validated['ended_at']);

            $result = $submit->handle($employee, $session, null, $proposedEnd, $validated['note'] ?? null);

            return (string) __(
                $result->applied ? 'attendance.replies.correction_applied' : 'attendance.replies.correction_pending',
                ['time' => $this->time($result->request->proposed_ended_at)],
            );
        });
    }

    /**
     * The employee asks to change the start and end of one of their recent
     * closed sessions (a forgotten check-in, a wrong check-out). A change
     * that only takes hours away applies at once; anything else goes to the
     * owner's corrections inbox. See SubmitCorrection.
     */
    public function fix(Request $request, AttendanceSession $attendanceSession, SubmitCorrection $submit): RedirectResponse
    {
        $validated = $request->validate([
            'started_at' => ['required', 'string', 'max:5'],
            'ended_at' => ['required', 'string', 'max:5'],
            'note' => ['required', 'string', 'max:2000'],
        ], [
            'note.required' => __('Say what happened, for the owner.'),
        ]);

        return $this->perform($request, function (Employee $employee) use ($attendanceSession, $submit, $validated): string {
            $session = $this->ownSession($employee, $attendanceSession);

            if ($session->ended_at === null) {
                throw AttendanceException::notClosed();
            }

            if (! $this->fixable($session, AlgerianDate::now()->utc())) {
                throw AttendanceException::fixTooOld(SubmitCorrection::FIX_WINDOW_DAYS);
            }

            $start = $this->nearestTo($session->started_at, $validated['started_at']);
            $end = $this->nextAfter($start, $validated['ended_at']);

            // The same time twice would read as a 24 hour session.
            if ($this->time($start) === $this->time($end)) {
                throw AttendanceException::invalidEndTime();
            }

            // The form shows minutes: a time left as it was keeps its stored seconds.
            $start = self::sameMinute($start, $session->started_at) ? $session->started_at : $start;
            $end = self::sameMinute($end, $session->ended_at) ? $session->ended_at : $end;

            if ($start->equalTo($session->started_at) && $end->equalTo($session->ended_at)) {
                throw AttendanceException::fixUnchanged();
            }

            $result = $submit->handle($employee, $session, $start, $end, $validated['note']);

            return $result->applied
                ? (string) __('attendance.replies.fix_applied', ['start' => $this->time($start), 'end' => $this->time($end)])
                : (string) __('attendance.replies.correction_pending');
        });
    }

    /**
     * Runs one employee action. A rule the employee broke (already checked in,
     * no open session...) is shown as a message, not as an error page.
     *
     * @param  callable(Employee): string  $action
     */
    private function perform(Request $request, callable $action): RedirectResponse
    {
        $employee = $this->employee($request);

        if ($employee === null) {
            return redirect()->route('work.show')->with('error', __('attendance.errors.session_expired'));
        }

        try {
            $message = $action($employee);
        } catch (AttendanceException $exception) {
            return back(303)->with('error', $exception->messageForEmployee());
        }

        return back(303)->with('success', $message);
    }

    private function employee(Request $request): ?Employee
    {
        $id = $request->session()->get(self::SESSION_KEY);
        $expires = (int) $request->session()->get(self::EXPIRES_KEY, 0);

        if (! is_int($id) || $expires < AlgerianDate::now()->getTimestamp()) {
            $this->forget($request);

            return null;
        }

        $employee = Employee::query()->find($id);
        $fingerprint = $employee === null ? null : app(AttendanceCode::class)->fingerprint($employee);

        // A replaced or removed code ends the sign-in made with the old one.
        if ($employee === null
            || ! $employee->isActive()
            || $fingerprint === null
            || ! hash_equals($fingerprint, (string) $request->session()->get(self::FINGERPRINT_KEY))) {
            $this->forget($request);

            return null;
        }

        return $employee;
    }

    private function forget(Request $request): void
    {
        $request->session()->forget([self::SESSION_KEY, self::EXPIRES_KEY, self::FINGERPRINT_KEY]);
    }

    /** A closed session recent enough for the employee to fix it here. */
    private function fixable(AttendanceSession $session, CarbonImmutable $now): bool
    {
        return $session->ended_at !== null
            && $session->started_at->gte($now->subDays(SubmitCorrection::FIX_WINDOW_DAYS));
    }

    private function validTime(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
            throw AttendanceException::invalidTimeFormat();
        }

        return $value;
    }

    /**
     * The first moment after $start at an HH:MM time (Algiers): the same day,
     * or the next one when the session crosses midnight. The start minute
     * itself counts as the next day, so it is refused as an end.
     */
    private function nextAfter(CarbonImmutable $start, string $value): CarbonImmutable
    {
        $moment = $this->atTime($start, $value);

        return ($moment->lte($start) ? $moment->addDay() : $moment)->utc();
    }

    /**
     * The moment at an HH:MM time (Algiers) closest to $reference: the day
     * before, the same day or the day after. For a session that began at
     * 22:00, a new start of 00:30 means just after midnight, not 21 hours
     * earlier.
     */
    private function nearestTo(CarbonImmutable $reference, string $value): CarbonImmutable
    {
        $sameDay = $this->atTime($reference, $value);
        $best = $sameDay;

        foreach ([$sameDay->subDay(), $sameDay->addDay()] as $candidate) {
            if (abs($candidate->getTimestamp() - $reference->getTimestamp()) < abs($best->getTimestamp() - $reference->getTimestamp())) {
                $best = $candidate;
            }
        }

        return $best->utc();
    }

    /** An HH:MM time (Algiers) on the Algiers day of $day. */
    private function atTime(CarbonImmutable $day, string $value): CarbonImmutable
    {
        return CarbonImmutable::instance(
            $day->setTimezone(AlgerianDate::TZ)->setTimeFromTimeString($this->validTime($value)),
        );
    }

    private static function sameMinute(CarbonImmutable $a, ?CarbonImmutable $b): bool
    {
        return $b !== null && $a->utc()->format('Y-m-d H:i') === $b->utc()->format('Y-m-d H:i');
    }

    private function ownSession(Employee $employee, AttendanceSession $session): AttendanceSession
    {
        if ($session->employee_id !== $employee->id) {
            throw AttendanceException::sessionNotFound();
        }

        return $session;
    }

    private function dashboard(Employee $employee, HoursBalance $balance): WorkDashboardData
    {
        $now = AlgerianDate::now()->utc();
        $hours = $balance->for($employee, $now);
        $settings = AttendanceSetting::current();
        $paidBreak = $settings->paid_break_minutes;

        $open = AttendanceSession::query()
            ->where('employee_id', $employee->id)
            ->open()
            ->with('breaks')
            ->first();
        $break = $open?->breaks->first(fn ($break): bool => $break->ended_at === null);

        $recent = AttendanceSession::query()
            ->where('employee_id', $employee->id)
            ->with('breaks')
            ->withExists(['correctionRequests as fix_pending' => fn ($query) => $query->pending()])
            ->orderByDesc('started_at')
            ->limit(10)
            ->get();

        $plannedEnd = $open === null ? null : PlannedEnd::meaningful($employee, $open->started_at);

        $recentMinutes = WorkedTime::minutesPerSession($recent, $now, $paidBreak);

        $correctionSession = AttendanceSession::query()
            ->where('employee_id', $employee->id)
            ->where('status', AttendanceStatus::AutoClosed)
            ->where('review_status', AttendanceReviewStatus::NeedsReview)
            // Answered already: waiting for the owner, or shortened by the employee.
            ->whereDoesntHave('correctionRequests', fn ($query) => $query->whereIn('status', [CorrectionStatus::Pending, CorrectionStatus::Approved]))
            ->orderByDesc('started_at')
            ->first();

        $reportSession = AttendanceSession::query()
            ->where('employee_id', $employee->id)
            ->whereNotNull('ended_at')
            ->whereNull('report')
            ->where('ended_at', '>=', $now->subHours(SaveSessionReport::WINDOW_HOURS))
            ->orderByDesc('started_at')
            ->first();

        return new WorkDashboardData(
            name: $employee->name,
            state: match (true) {
                $open === null => 'offline',
                $break !== null => 'away',
                default => 'working',
            },
            serverNow: $now->toIso8601String(),
            sessionStartedAt: $open?->started_at->toIso8601String(),
            breakStartedAt: $break?->started_at->toIso8601String(),
            todayWorkedMinutes: $hours['today']['worked'],
            today: WorkHoursPeriodData::fromPeriod($hours['today']),
            week: WorkHoursPeriodData::fromPeriod($hours['week']),
            month: WorkHoursPeriodData::fromPeriod($hours['month']),
            recent: array_values($recent->map(fn (AttendanceSession $session): WorkSessionData => WorkSessionData::fromSession(
                $session,
                $recentMinutes[$session->id] ?? 0,
                canFix: $this->fixable($session, $now) && ! $session->getAttribute('fix_pending'),
                fixPending: (bool) $session->getAttribute('fix_pending'),
            ))->all()),
            correction: $correctionSession === null ? null : [
                'id' => $correctionSession->id,
                'label' => $correctionSession->started_at->setTimezone(AlgerianDate::TZ)->format('D d M, H:i'),
                'endTime' => $this->time($correctionSession->ended_at ?? $now),
            ],
            reportPrompt: $reportSession === null ? null : [
                'id' => $reportSession->id,
                'label' => $reportSession->started_at->setTimezone(AlgerianDate::TZ)->format('D d M'),
            ],
            plannedEndLabel: $plannedEnd === null ? null : $this->time($plannedEnd),
            askStopTimeAfter: $plannedEnd?->addMinutes(PlannedEnd::OVERDUE_AFTER_MINUTES)->toIso8601String(),
            fixWindowDays: SubmitCorrection::FIX_WINDOW_DAYS,
            selfCorrectionEnabled: $settings->self_correction_enabled,
        );
    }

    /**
     * @return array<string, array{int, int, string}> limiter key => [max wrong codes, window in seconds, scope]
     */
    private function codeLimits(string $ip): array
    {
        return [
            'work-fail-minute:'.$ip => [self::FAILS_PER_MINUTE, 60, 'address'],
            'work-fail-hour:'.$ip => [self::FAILS_PER_HOUR, 3600, 'address'],
            'work-fail-all' => [self::FAILS_PER_HOUR_ALL, 3600, 'all'],
            'work-fail-day-all' => [self::FAILS_PER_DAY_ALL, 86400, 'all'],
        ];
    }

    /** The refusal once a limit is reached: a short wait for one address, a longer pause for everyone. */
    private function tooManyCodes(string $scope): RedirectResponse
    {
        return back(303)->withErrors(['code' => __($scope === 'all'
            ? 'attendance.errors.code_entry_paused'
            : 'attendance.errors.too_many_attempts')]);
    }

    private function time(CarbonImmutable $at): string
    {
        return $at->setTimezone(AlgerianDate::TZ)->format('H:i');
    }
}
