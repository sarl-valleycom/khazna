<?php

use App\Attendance\AttendanceCode;
use App\Attendance\PlannedEnd;
use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceStatus;
use App\Enums\CorrectionStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\AttendanceBreak;
use App\Models\AttendanceSession;
use App\Models\AttendanceSetting;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function forgotAt(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'Africa/Algiers');
}

/** A moment shown as Algiers wall-clock time, to the minute. */
function forgotLocal(?CarbonImmutable $moment): ?string
{
    return $moment?->setTimezone('Africa/Algiers')->format('Y-m-d H:i');
}

/** Signs the employee in on the /work page (a new one when none is given). */
function forgotSignIn(object $test, ?Employee $employee = null): Employee
{
    $employee ??= Employee::factory()->create();
    $code = app(AttendanceCode::class)->generate($employee);

    $test->post(route('work.enter'), ['code' => $code])->assertRedirect(route('work.show'));

    return $employee;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function forgotSession(Employee $employee, string $start, ?string $end, array $attributes = []): AttendanceSession
{
    return AttendanceSession::factory()->create([
        'employee_id' => $employee->id,
        'started_at' => forgotAt($start)->utc(),
        'ended_at' => $end === null ? null : forgotAt($end)->utc(),
        'status' => $end === null ? AttendanceStatus::Open : AttendanceStatus::Closed,
        ...$attributes,
    ]);
}

function forgotReason(AttendanceSession $session): mixed
{
    return Activity::query()
        ->where('subject_type', AttendanceSession::class)
        ->where('subject_id', $session->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail()
        ->getExtraProperty('reason');
}

// Checking out late: "I stopped at 17:00".

test('an employee who checks out late can give the time they really stopped', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 21:04:00'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-23 09:00:00', null);
    $break = AttendanceBreak::factory()->open()->create([
        'session_id' => $session->id,
        'started_at' => forgotAt('2026-11-23 16:30:00')->utc(),
    ]);

    // 09:00 to 17:00 less the 30 minute break.
    $this->post(route('work.check-out'), ['ended_at' => '17:00'])
        ->assertSessionHas('success', 'Checked out at 17:00. Worked 7h 30m today.');

    $session->refresh();

    expect(forgotLocal($session->ended_at))->toBe('2026-11-23 17:00')
        ->and($session->status)->toBe(AttendanceStatus::Closed)
        ->and($session->review_status)->toBe(AttendanceReviewStatus::Ok)
        ->and(forgotLocal($break->refresh()->ended_at))->toBe('2026-11-23 17:00')
        ->and(forgotReason($session))->toBe('Checked out at 21:04 and said they stopped working at 17:00.');
});

test('a stop time in the future, before check-in or malformed is refused', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 16:00:00'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-23 09:00:00', null);

    $this->post(route('work.check-out'), ['ended_at' => '17:00'])
        ->assertSessionHas('error', 'The end time must be after the start time and not in the future.');

    // Before the check-in it can only mean tomorrow, which is in the future too.
    $this->post(route('work.check-out'), ['ended_at' => '08:00'])
        ->assertSessionHas('error', 'The end time must be after the start time and not in the future.');

    $this->post(route('work.check-out'), ['ended_at' => '7pm'])
        ->assertSessionHas('error', 'Use HH:MM in Algiers time.');

    expect($session->refresh()->isOpen())->toBeTrue();
});

test('giving the current minute simply checks out now', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 17:00:30'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-23 09:00:00', null);

    $this->post(route('work.check-out'), ['ended_at' => '17:00'])->assertSessionHas('success');

    expect($session->refresh()->ended_at?->equalTo(forgotAt('2026-11-23 17:00:30')))->toBeTrue()
        ->and(forgotReason($session))->toBeNull();
});

test('the page knows from when to ask for the stop time', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 18:30:00'));

    $scheduled = forgotSignIn($this, Employee::factory()->scheduled('09:00', '17:00')->create());
    forgotSession($scheduled, '2026-11-23 09:00:00', null);

    $this->get(route('work.show'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.plannedEndLabel', '17:00')
        ->where('dashboard.askStopTimeAfter', forgotAt('2026-11-23 18:00:00')->utc()->toIso8601String()));

    // No schedule: the check-in plus the expected daily hours.
    $flexible = forgotSignIn($this, Employee::factory()->create(['expected_minutes_per_day' => 360]));
    forgotSession($flexible, '2026-11-23 10:00:00', null);

    $this->get(route('work.show'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.plannedEndLabel', '16:00')
        ->where('dashboard.askStopTimeAfter', forgotAt('2026-11-23 17:00:00')->utc()->toIso8601String()));

    // Neither a schedule nor expected hours: nothing to compare with.
    $free = forgotSignIn($this, Employee::factory()->create(['expected_minutes_per_day' => 0]));
    forgotSession($free, '2026-11-23 10:00:00', null);

    $this->get(route('work.show'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.plannedEndLabel', null)
        ->where('dashboard.askStopTimeAfter', null));
});

// Fixing the times of a recent session.

test('a fix that only shortens a session applies at once', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-24 10:00:00'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-23 09:00:00', '2026-11-23 19:00:00');

    $this->post(route('work.fix', $session), ['started_at' => '09:30', 'ended_at' => '17:00', 'note' => 'Left at five'])
        ->assertSessionHas('success', 'Times changed to 09:30 - 17:00. Thank you.');

    $session->refresh();
    $request = CorrectionRequest::query()->sole();

    expect(forgotLocal($session->started_at))->toBe('2026-11-23 09:30')
        ->and(forgotLocal($session->ended_at))->toBe('2026-11-23 17:00')
        ->and($session->review_status)->toBe(AttendanceReviewStatus::Ok)
        ->and($request->status)->toBe(CorrectionStatus::Approved)
        ->and(forgotLocal($request->proposed_started_at))->toBe('2026-11-23 09:30')
        ->and($request->note)->toBe('Left at five')
        ->and(forgotReason($session))->toBe('Corrected by the employee.');
});

test('a fix that adds hours waits for the owner, and approving moves both times', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-24 10:00:00'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-23 11:00:00', '2026-11-23 17:00:00');

    $this->post(route('work.fix', $session), ['started_at' => '09:00', 'ended_at' => '17:00', 'note' => 'Forgot to check in'])
        ->assertSessionHas('success', 'Thanks. Your correction is waiting for the owner to approve.');

    $request = CorrectionRequest::query()->sole();

    expect($request->status)->toBe(CorrectionStatus::Pending)
        ->and(forgotLocal($request->proposed_started_at))->toBe('2026-11-23 09:00')
        ->and(forgotLocal($request->proposed_ended_at))->toBe('2026-11-23 17:00')
        ->and(forgotLocal($session->refresh()->started_at))->toBe('2026-11-23 11:00');

    $this->get(route('work.show'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.recent.0.fixPending', true)
        ->where('dashboard.recent.0.canFix', false));

    $this->actingAsRole(Role::Owner);

    $this->get(route('attendance.corrections.index'))->assertInertia(fn (Assert $page) => $page
        ->where('requests.0.proposedStartedAt', forgotAt('2026-11-23 09:00:00')->utc()->toIso8601String()));

    $this->patch(route('attendance.corrections.approve', $request), ['reason' => 'Confirmed with the team lead.'])
        ->assertSessionHasNoErrors();

    $session->refresh();

    expect(forgotLocal($session->started_at))->toBe('2026-11-23 09:00')
        ->and(forgotLocal($session->ended_at))->toBe('2026-11-23 17:00')
        ->and($request->refresh()->status)->toBe(CorrectionStatus::Approved);
});

test('a fix cannot overlap another session', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-24 10:00:00'));
    $employee = forgotSignIn($this);
    forgotSession($employee, '2026-11-23 09:00:00', '2026-11-23 12:00:00');
    $afternoon = forgotSession($employee, '2026-11-23 13:00:00', '2026-11-23 17:00:00');

    $this->post(route('work.fix', $afternoon), ['started_at' => '11:00', 'ended_at' => '17:00', 'note' => 'Came back early'])
        ->assertSessionHas('error', 'Those times overlap another of your sessions.');

    expect(CorrectionRequest::query()->count())->toBe(0);
});

test('only your own recent closed sessions can be fixed, and only with a change and a note', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-12-01 10:00:00'));
    $employee = forgotSignIn($this);
    $old = forgotSession($employee, '2026-11-23 09:00:00', '2026-11-23 17:00:00');
    $recent = forgotSession($employee, '2026-11-30 09:00:00', '2026-11-30 17:00:00');
    $open = forgotSession($employee, '2026-12-01 09:00:00', null);
    $someoneElse = forgotSession(Employee::factory()->create(), '2026-11-30 09:00:00', '2026-11-30 17:00:00');
    $payload = ['started_at' => '08:30', 'ended_at' => '17:00', 'note' => 'Came in early'];

    $this->post(route('work.fix', $old), $payload)
        ->assertSessionHas('error', 'You can only fix sessions from the last 7 days. Ask the owner.');
    $this->post(route('work.fix', $open), $payload)
        ->assertSessionHas('error', 'You can only correct a closed session.');
    $this->post(route('work.fix', $someoneElse), $payload)
        ->assertSessionHas('error', 'That session was not found.');
    $this->post(route('work.fix', $recent), [...$payload, 'started_at' => '09:00'])
        ->assertSessionHas('error', 'Those are already the recorded times.');
    $this->post(route('work.fix', $recent), [...$payload, 'note' => ''])
        ->assertSessionHasErrors('note');

    expect(CorrectionRequest::query()->count())->toBe(0);

    $this->get(route('work.show'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.recent.0.id', $open->id)
        ->where('dashboard.recent.0.canFix', false)
        ->where('dashboard.recent.1.id', $recent->id)
        ->where('dashboard.recent.1.canFix', true)
        ->where('dashboard.recent.2.id', $old->id)
        ->where('dashboard.recent.2.canFix', false));
});

test('with self-correction off even a shorter session waits for the owner', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-24 10:00:00'));
    AttendanceSetting::current()->update(['self_correction_enabled' => false]);
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-23 09:00:00', '2026-11-23 19:00:00');

    $this->post(route('work.fix', $session), ['started_at' => '09:00', 'ended_at' => '17:00', 'note' => 'Left at five'])
        ->assertSessionHas('success', 'Thanks. Your correction is waiting for the owner to approve.');

    expect(CorrectionRequest::query()->sole()->status)->toBe(CorrectionStatus::Pending)
        ->and(CorrectionRequest::query()->sole()->proposed_started_at)->toBeNull()
        ->and(forgotLocal($session->refresh()->ended_at))->toBe('2026-11-23 19:00');

    $this->get(route('work.show'))->assertInertia(fn (Assert $page) => $page->where('dashboard.selfCorrectionEnabled', false));
});

test('approving a fix that would now overlap another session is refused', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-24 10:00:00'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-23 13:00:00', '2026-11-23 17:00:00');

    $this->post(route('work.fix', $session), ['started_at' => '11:00', 'ended_at' => '17:00', 'note' => 'Started earlier'])
        ->assertSessionHas('success');

    // The owner records a morning session before deciding on the request.
    forgotSession($employee, '2026-11-23 10:00:00', '2026-11-23 12:00:00');

    $this->actingAsRole(Role::Owner);

    $this->patch(route('attendance.corrections.approve', CorrectionRequest::query()->sole()), ['reason' => 'Checked'])
        ->assertSessionHasErrors('proposed_ended_at');

    expect(forgotLocal($session->refresh()->started_at))->toBe('2026-11-23 13:00')
        ->and(CorrectionRequest::query()->sole()->status)->toBe(CorrectionStatus::Pending);
});

// The owner checks someone out from the presence page.

test('the owner can check out someone who forgot, at the time they stopped', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 21:00:00'));
    $employee = Employee::factory()->scheduled('09:00', '17:00')->create(['name' => 'Karim']);
    $session = forgotSession($employee, '2026-11-23 09:00:00', null);
    $break = AttendanceBreak::factory()->open()->create([
        'session_id' => $session->id,
        'started_at' => forgotAt('2026-11-23 16:30:00')->utc(),
    ]);
    $owner = $this->actingAsRole(Role::Owner);

    $page = $this->get(route('attendance.presence.index'))->assertOk()->viewData('page');
    $row = collect($page['props']['presence'])->firstWhere('employeeId', $employee->id);

    expect($row['sessionId'])->toBe($session->id)
        ->and($row['checkedInLabel'])->toBe('Mon 23 Nov, 09:00')
        ->and($row['plannedEndLabel'])->toBe('17:00')
        ->and($row['overdue'])->toBeTrue()
        ->and($row['suggestedEndLocal'])->toBe('2026-11-23T17:00');

    $this->post(route('attendance.sessions.check-out', $session), [
        'ended_at' => '2026-11-23T17:00',
        'reason' => 'Left at five, forgot to check out.',
    ])
        ->assertStatus(303)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Karim checked out at 17:00.');

    $session->refresh();

    expect(forgotLocal($session->ended_at))->toBe('2026-11-23 17:00')
        ->and($session->status)->toBe(AttendanceStatus::Closed)
        ->and($session->closed_by)->toBe($owner->id)
        ->and(forgotLocal($break->refresh()->ended_at))->toBe('2026-11-23 17:00')
        ->and(forgotReason($session))->toBe('Left at five, forgot to check out.');
});

test('presence suggests now while the planned end is still ahead', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 15:00:00'));
    $employee = Employee::factory()->scheduled('09:00', '17:00')->create();
    forgotSession($employee, '2026-11-23 09:00:00', null);
    $this->actingAsRole(Role::Owner);

    $page = $this->get(route('attendance.presence.index'))->viewData('page');
    $row = collect($page['props']['presence'])->firstWhere('employeeId', $employee->id);

    expect($row['overdue'])->toBeFalse()
        ->and($row['suggestedEndLocal'])->toBe('2026-11-23T15:00');
});

test('the owner check-out refuses a closed session, a bad time and a missing reason', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 21:00:00'));
    $employee = Employee::factory()->create();
    $closed = forgotSession($employee, '2026-11-22 09:00:00', '2026-11-22 17:00:00');
    $open = forgotSession($employee, '2026-11-23 09:00:00', null);
    $this->actingAsRole(Role::Owner);

    $this->post(route('attendance.sessions.check-out', $closed), ['ended_at' => '2026-11-22T16:00', 'reason' => 'x'])
        ->assertSessionHasErrors(['ended_at' => 'This employee has already checked out.']);
    $this->post(route('attendance.sessions.check-out', $open), ['ended_at' => '2026-11-23T08:00', 'reason' => 'x'])
        ->assertSessionHasErrors(['ended_at' => 'The end time must be after the check-in time and not in the future.']);
    $this->post(route('attendance.sessions.check-out', $open), ['ended_at' => '2026-11-23T22:00', 'reason' => 'x'])
        ->assertSessionHasErrors(['ended_at' => 'The end time cannot be in the future.']);
    $this->post(route('attendance.sessions.check-out', $open), ['ended_at' => '2026-11-23T17:00', 'reason' => ''])
        ->assertSessionHasErrors('reason');

    expect($open->refresh()->isOpen())->toBeTrue()
        ->and(forgotLocal($closed->refresh()->ended_at))->toBe('2026-11-22 17:00');
});

test('only the owner can check someone out', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 21:00:00'));
    $session = forgotSession(Employee::factory()->create(), '2026-11-23 09:00:00', null);

    $this->post(route('attendance.sessions.check-out', $session), ['ended_at' => '2026-11-23T17:00', 'reason' => 'x'])
        ->assertRedirect(route('login'));

    foreach ([Role::Finance, Role::AccountManager] as $role) {
        $this->actingAsRole($role);

        $this->post(route('attendance.sessions.check-out', $session), ['ended_at' => '2026-11-23T17:00', 'reason' => 'x'])
            ->assertForbidden();
    }

    expect($session->refresh()->isOpen())->toBeTrue();
});

// Review findings: what a self-applied change may and may not do.

test('shortening an auto-closed session applies but leaves it for the owner to review', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 10:00:00'));
    $employee = forgotSignIn($this);
    // 15 hours, closed at 23:59 three days ago: outside the 24h window and over 12 hours.
    $session = AttendanceSession::factory()->autoClosed()->create([
        'employee_id' => $employee->id,
        'started_at' => forgotAt('2026-11-20 09:00:00')->utc(),
        'ended_at' => forgotAt('2026-11-20 23:59:00')->utc(),
    ]);

    $this->post(route('work.correct', $session), ['ended_at' => '23:58'])->assertSessionHas('success');

    expect(forgotLocal($session->refresh()->ended_at))->toBe('2026-11-20 23:58')
        ->and($session->review_status)->toBe(AttendanceReviewStatus::NeedsReview);

    // The card does not come back for a session the employee already answered.
    $this->get(route('work.show'))->assertInertia(fn (Assert $page) => $page->where('dashboard.correction', null));

    // Sending the same time again is not a change: it waits for the owner.
    $this->post(route('work.correct', $session), ['ended_at' => '23:58'])
        ->assertSessionHas('success', 'Thanks. Your correction is waiting for the owner to approve.');

    expect($session->refresh()->review_status)->toBe(AttendanceReviewStatus::NeedsReview)
        ->and(CorrectionRequest::query()->where('status', CorrectionStatus::Pending)->count())->toBe(1);
});

test('a session older than the fix window only changes through the owner, even shorter', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-30 10:00:00'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-10-30 09:00:00', '2026-10-30 17:00:00');

    $this->post(route('work.correct', $session), ['ended_at' => '16:00'])
        ->assertSessionHas('success', 'Thanks. Your correction is waiting for the owner to approve.');

    expect(forgotLocal($session->refresh()->ended_at))->toBe('2026-10-30 17:00')
        ->and(CorrectionRequest::query()->sole()->status)->toBe(CorrectionStatus::Pending);
});

test('a malformed owner check-out time is a validation error, not a crash', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-23 21:00:00'));
    $session = forgotSession(Employee::factory()->create(), '2026-11-23 09:00:00', null);
    $this->actingAsRole(Role::Owner);

    foreach (['garbage', '2026-11-23 17:00'] as $value) {
        $this->post(route('attendance.sessions.check-out', $session), ['ended_at' => $value, 'reason' => 'x'])
            ->assertStatus(302)
            ->assertSessionHasErrors('ended_at');
    }

    expect($session->refresh()->isOpen())->toBeTrue();
});

test('a night schedule ends the next morning, also for a check-in after midnight', function () {
    $night = Employee::factory()->scheduled('22:00', '06:00')->create();
    $day = Employee::factory()->scheduled('09:00', '17:00')->create();

    expect(forgotLocal(PlannedEnd::for($night, forgotAt('2026-11-22 21:55:00'))))->toBe('2026-11-23 06:00')
        ->and(forgotLocal(PlannedEnd::for($night, forgotAt('2026-11-23 00:30:00'))))->toBe('2026-11-23 06:00')
        ->and(forgotLocal(PlannedEnd::for($day, forgotAt('2026-11-23 09:05:00'))))->toBe('2026-11-23 17:00')
        // An evening extra session has no plan to compare with.
        ->and(PlannedEnd::meaningful($day, forgotAt('2026-11-23 18:00:00')->utc()))->toBeNull();
});

test('fixing an overnight session can move its start past midnight', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-24 10:00:00'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-22 22:00:00', '2026-11-23 06:00:00');

    $this->post(route('work.fix', $session), ['started_at' => '00:30', 'ended_at' => '06:00', 'note' => 'Arrived after midnight'])
        ->assertSessionHas('success', 'Times changed to 00:30 - 06:00. Thank you.');

    expect(forgotLocal($session->refresh()->started_at))->toBe('2026-11-23 00:30')
        ->and(forgotLocal($session->ended_at))->toBe('2026-11-23 06:00');
});

test('the same start and end time is refused instead of becoming a 24 hour session', function () {
    CarbonImmutable::setTestNow(forgotAt('2026-11-24 10:00:00'));
    $employee = forgotSignIn($this);
    $session = forgotSession($employee, '2026-11-23 09:00:00', '2026-11-23 17:00:00');

    $this->post(route('work.fix', $session), ['started_at' => '09:00', 'ended_at' => '09:00', 'note' => 'Oops'])
        ->assertSessionHas('error', 'The end time must be after the start time and not in the future.');

    expect(CorrectionRequest::query()->count())->toBe(0);
});
