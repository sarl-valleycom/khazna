<?php

use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Enums\CorrectionStatus;
use App\Enums\EmployeeStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\AttendanceBreak;
use App\Models\AttendanceSession;
use App\Models\AttendanceSetting;
use App\Models\CorrectionRequest;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// The fixtures record work on 16-17 Nov 2026; manual sessions cannot lie in the future,
// so the clock starts after them. Tests that need a specific moment set their own.
beforeEach(function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-30 12:00:00'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function adminAt(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'Africa/Algiers');
}

/**
 * @param  array<string, mixed>  $attributes
 */
function adminSessionFor(Employee $employee, string $startedAt, ?string $endedAt, array $attributes = []): AttendanceSession
{
    return AttendanceSession::factory()->create([
        'employee_id' => $employee->id,
        'started_at' => adminAt($startedAt)->utc(),
        'ended_at' => $endedAt === null ? null : adminAt($endedAt)->utc(),
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function adminSessionPayload(Employee $employee, array $overrides = []): array
{
    return [
        'employee_id' => $employee->id,
        'started_at' => '2026-11-16T09:00',
        'ended_at' => '2026-11-16T17:00',
        'report' => 'Fixed the import.',
        'blockers' => null,
        'reason' => 'Paper timesheet',
        ...$overrides,
    ];
}

function adminEmployee(string $name): Employee
{
    return Employee::factory()->create(['name' => $name]);
}

test('guests are redirected and account managers cannot open the attendance pages', function () {
    $this->get(route('attendance.sessions.index'))->assertRedirect(route('login'));
    $this->get(route('attendance.presence.index'))->assertRedirect(route('login'));
    $this->get(route('attendance.corrections.index'))->assertRedirect(route('login'));
    $this->get(route('attendance.settings.edit'))->assertRedirect(route('login'));

    $this->actingAsRole(Role::AccountManager);

    $this->get(route('attendance.sessions.index'))->assertForbidden();
    $this->get(route('attendance.sessions.export'))->assertForbidden();
    $this->get(route('attendance.presence.index'))->assertForbidden();
    $this->get(route('attendance.summary.index'))->assertForbidden();
    $this->get(route('attendance.corrections.index'))->assertForbidden();
    $this->get(route('attendance.settings.edit'))->assertForbidden();
});

test('finance reads attendance like HR but cannot add, approve or delete sessions, or decide corrections', function () {
    $employee = adminEmployee('Alice');
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $open = adminSessionFor(adminEmployee('Bob'), '2026-11-30 09:00:00', null);
    $before = $session->only(['started_at', 'ended_at', 'review_status']);

    $this->actingAsRole(Role::Finance);

    $this->get(route('attendance.sessions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('attendance/Sessions')
            ->where('total', 2)
            ->where('auth.user.abilities.view-attendance', true)
            ->where('auth.user.abilities.manage-attendance', false));
    $this->get(route('attendance.sessions.export'))->assertOk();
    $this->get(route('attendance.presence.index'))->assertOk();
    $this->get(route('attendance.summary.index'))->assertOk();
    $this->get(route('attendance.holidays.index'))->assertOk();
    $this->get(route('attendance.leave.index'))->assertOk();
    $this->get(route('attendance.settings.edit'))->assertOk();
    $this->get(route('attendance.corrections.index'))->assertForbidden();

    $this->post(route('attendance.sessions.store'), adminSessionPayload($employee))->assertForbidden();
    $this->post(route('attendance.sessions.approve', $session), ['reason' => 'x'])->assertForbidden();
    $this->post(route('attendance.sessions.check-out', $open), ['ended_at' => '2026-11-30T11:00', 'reason' => 'x'])->assertForbidden();
    $this->delete(route('attendance.sessions.destroy', $session), ['reason' => 'x'])->assertForbidden();
    $this->patch(route('attendance.settings.update'), [
        'auto_close_time' => '20:00',
        'paid_break_minutes' => 30,
        'self_correction_enabled' => true,
        'self_correction_hours' => 24,
    ])->assertForbidden();

    expect(AttendanceSession::query()->count())->toBe(2)
        ->and($session->refresh()->only(['started_at', 'ended_at', 'review_status']))->toEqual($before)
        ->and($open->refresh()->isOpen())->toBeTrue();
});

test('finance edits a session, with a reason kept in the audit log', function () {
    $employee = adminEmployee('Alice');
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00');

    $this->actingAsRole(Role::Finance);

    $this->get(route('attendance.sessions.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.abilities', fn ($abilities) => $abilities['attendance.edit'] === true && $abilities['team.manage'] === false));

    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($employee, ['ended_at' => '2026-11-16T15:30', 'reason' => '']))
        ->assertSessionHasErrors('reason');
    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($employee, ['ended_at' => '2026-11-16T15:30']))
        ->assertSessionHasNoErrors();

    expect($session->refresh()->ended_at->setTimezone('Africa/Algiers')->format('H:i'))->toBe('15:30');

    $log = Activity::query()->where('subject_type', $session->getMorphClass())->where('subject_id', $session->id)->latest('id')->first();
    expect($log?->causer_id)->toBe(auth()->id())
        ->and(json_encode($log))->toContain('Paper timesheet');
});

test('a finance edit never checks someone out, reopens, approves or answers a correction on the side', function () {
    $alice = adminEmployee('Alice');
    $bob = adminEmployee('Bob');
    $open = adminSessionFor($bob, '2026-11-30 09:00:00', null);
    $review = adminSessionFor($alice, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $asked = adminSessionFor($alice, '2026-11-17 09:00:00', '2026-11-17 17:00:00');
    $correction = CorrectionRequest::factory()->create(['session_id' => $asked->id, 'employee_id' => $alice->id]);
    $edit = fn (AttendanceSession $session, Employee $employee, array $changes): TestResponse => $this->patch(
        route('attendance.sessions.update', $session), adminSessionPayload($employee, $changes),
    );

    $this->actingAsRole(Role::Finance);

    // Open stays open, finished stays finished.
    $edit($open, $bob, ['started_at' => '2026-11-30T09:00', 'ended_at' => '2026-11-30T11:00'])->assertSessionHasErrors('ended_at');
    $edit($review, $alice, ['ended_at' => null])->assertSessionHasErrors('ended_at');
    expect($open->refresh()->isOpen())->toBeTrue()
        ->and($review->refresh()->isOpen())->toBeFalse();

    // An open session's start and a session waiting for review can be edited, and keep their place.
    $edit($open, $bob, ['started_at' => '2026-11-30T08:30', 'ended_at' => null])->assertSessionHasNoErrors();
    $edit($review, $alice, ['ended_at' => '2026-11-16T16:00'])->assertSessionHasNoErrors();
    expect($open->refresh()->isOpen())->toBeTrue()
        ->and($review->refresh()->review_status)->toBe(AttendanceReviewStatus::NeedsReview);

    // A pending correction keeps the times as they are, but not the report.
    $times = ['started_at' => '2026-11-17T09:00', 'ended_at' => '2026-11-17T17:00'];
    $edit($asked, $alice, [...$times, 'started_at' => '2026-11-17T09:05'])->assertSessionHasErrors('ended_at');
    $edit($asked, $alice, [...$times, 'report' => 'Called the client.'])->assertSessionHasNoErrors();
    expect($asked->refresh()->report)->toBe('Called the client.')
        ->and($correction->refresh()->status)->toBe(CorrectionStatus::Pending);

    // The owner's edit still decides all of it.
    $this->actingAsRole(Role::Owner);
    $edit($review, $alice, ['ended_at' => '2026-11-16T16:30'])->assertSessionHasNoErrors();
    $edit($asked, $alice, [...$times, 'started_at' => '2026-11-17T09:05'])->assertSessionHasNoErrors();
    expect($review->refresh()->review_status)->toBe(AttendanceReviewStatus::Approved)
        ->and($correction->refresh()->status)->toBe(CorrectionStatus::Rejected);
});

test('account managers and technical users cannot edit a session', function (Role $role) {
    $employee = adminEmployee('Alice');
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00');

    $this->actingAsRole($role);
    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($employee))->assertForbidden();
    $this->post(route('attendance.sessions.check-out', $session), ['ended_at' => '2026-11-16T11:00', 'reason' => 'x'])->assertForbidden();
})->with([Role::AccountManager, Role::Technical]);

test('the owner gets both attendance abilities', function () {
    $this->actingAsRole(Role::Owner);

    $this->get(route('attendance.sessions.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.abilities.view-attendance', true)
            ->where('auth.user.abilities.manage-attendance', true));
});

test('the session list filters by employee, date and status', function () {
    $alice = Employee::factory()->create(['name' => 'Alice']);
    $bob = Employee::factory()->create(['name' => 'Bob']);

    adminSessionFor($alice, '2026-11-16 09:00:00', '2026-11-16 17:00:00');
    adminSessionFor($bob, '2026-11-17 09:00:00', '2026-11-17 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);

    $this->actingAsRole(Role::Owner);

    $this->get(route('attendance.sessions.index', [
        'q' => 'Ali',
        'employee' => $alice->id,
        'status' => AttendanceStatus::Closed->value,
        'from' => '2026-11-16',
        'to' => '2026-11-16',
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('attendance/Sessions')
            ->where('total', 1)
            ->where('sessions.0.employeeName', 'Alice')
            ->missing('sessions.0.officeName')
            ->where('filters.employee', $alice->id)
            ->missing('filters.office')
            ->where('filters.status', AttendanceStatus::Closed->value));

    $this->get(route('attendance.sessions.index', ['employee' => $bob->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('total', 1)
            ->where('sessions.0.employeeName', 'Bob'));

    $this->get(route('attendance.sessions.index', ['from' => '2026-11-18']))
        ->assertInertia(fn (Assert $page) => $page->where('total', 0));
});

test('the owner can add a session with a reason and it is audited', function () {
    $employee = Employee::factory()->create();
    $this->actingAsRole(Role::Owner);

    $this->post(route('attendance.sessions.store'), adminSessionPayload($employee))
        ->assertStatus(303)
        ->assertSessionHasNoErrors();

    $session = AttendanceSession::query()->sole();

    expect($session->employee_id)->toBe($employee->id)
        ->and($session->source)->toBe(AttendanceSource::Admin)
        ->and($session->status)->toBe(AttendanceStatus::Closed)
        ->and($session->review_status)->toBe(AttendanceReviewStatus::Approved)
        ->and($session->started_at?->toDateTimeString())->toBe('2026-11-16 08:00:00')
        ->and($session->ended_at?->toDateTimeString())->toBe('2026-11-16 16:00:00')
        ->and($session->report)->toBe('Fixed the import.');

    $activity = Activity::query()
        ->where('subject_type', AttendanceSession::class)
        ->where('event', 'created')
        ->latest('id')
        ->firstOrFail();

    expect($activity->getExtraProperty('reason'))->toBe('Paper timesheet');
});

test('a manual session without a reason is refused', function () {
    $employee = Employee::factory()->create();
    $this->actingAsRole(Role::Owner);

    $this->post(route('attendance.sessions.store'), adminSessionPayload($employee, ['reason' => '']))
        ->assertSessionHasErrors('reason');

    expect(AttendanceSession::query()->count())->toBe(0);
});

test('an employee cannot have two open sessions even through the admin form', function () {
    $employee = Employee::factory()->create();
    $this->actingAsRole(Role::Owner);

    $this->post(route('attendance.sessions.store'), adminSessionPayload($employee, [
        'ended_at' => null,
        'started_at' => '2026-11-16T09:00',
    ]))->assertSessionHasNoErrors();

    $this->post(route('attendance.sessions.store'), adminSessionPayload($employee, [
        'ended_at' => null,
        'started_at' => '2026-11-16T10:00',
    ]))->assertSessionHasErrors('ended_at');

    expect(AttendanceSession::query()->open()->count())->toBe(1);
});

test('editing a session records the old and new values with a reason', function () {
    $employee = Employee::factory()->create();
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00');
    $this->actingAsRole(Role::Owner);

    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($employee, [
        'started_at' => '2026-11-16T09:30',
        'ended_at' => '2026-11-16T18:00',
        'reason' => 'Employee stayed late.',
    ]))->assertStatus(303)->assertSessionHasNoErrors();

    $session->refresh();

    expect($session->started_at?->toDateTimeString())->toBe('2026-11-16 08:30:00')
        ->and($session->ended_at?->toDateTimeString())->toBe('2026-11-16 17:00:00')
        ->and($session->review_status)->toBe(AttendanceReviewStatus::Approved);

    $activity = Activity::query()
        ->where('subject_type', AttendanceSession::class)
        ->where('subject_id', $session->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    $changes = $activity->changes()->toArray();

    expect($activity->getExtraProperty('reason'))->toBe('Employee stayed late.')
        ->and($changes['old']['ended_at'] ?? null)->toContain('16:00:00')
        ->and($changes['attributes']['ended_at'] ?? null)->toContain('17:00:00');
});

test('editing an auto-closed session keeps its status and clears the review flag', function () {
    $employee = Employee::factory()->create();
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $this->actingAsRole(Role::Owner);

    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($employee, [
        'ended_at' => '2026-11-16T18:30',
    ]))->assertSessionHasNoErrors();

    expect($session->refresh()->status)->toBe(AttendanceStatus::AutoClosed)
        ->and($session->review_status)->toBe(AttendanceReviewStatus::Approved);
});

test('a session cannot be moved to another employee', function () {
    $employee = Employee::factory()->create();
    $other = Employee::factory()->create();
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00');
    $this->actingAsRole(Role::Owner);

    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($other))
        ->assertSessionHasErrors('employee_id');

    expect($session->refresh()->employee_id)->toBe($employee->id);
});

test('the owner approves a session with a reason', function () {
    $employee = Employee::factory()->create();
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $this->actingAsRole(Role::Owner);

    $this->post(route('attendance.sessions.approve', $session), ['reason' => 'End time checked.'])
        ->assertStatus(303);

    expect($session->refresh()->review_status)->toBe(AttendanceReviewStatus::Approved);

    $activity = Activity::query()
        ->where('subject_type', AttendanceSession::class)
        ->where('subject_id', $session->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    expect($activity->getExtraProperty('reason'))->toBe('End time checked.');
});

test('deleting a session deletes its breaks and keeps the reason in the audit log', function () {
    $employee = Employee::factory()->create();
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00');
    $break = AttendanceBreak::factory()->create([
        'session_id' => $session->id,
        'started_at' => adminAt('2026-11-16 12:00:00')->utc(),
        'ended_at' => adminAt('2026-11-16 12:30:00')->utc(),
    ]);
    $this->actingAsRole(Role::Owner);

    $this->delete(route('attendance.sessions.destroy', $session), ['reason' => 'Duplicate entry.'])
        ->assertStatus(303);

    expect(AttendanceSession::withTrashed()->whereKey($session->id)->sole()->deleted_at)->not->toBeNull()
        ->and(AttendanceBreak::withTrashed()->whereKey($break->id)->sole()->deleted_at)->not->toBeNull();

    $activity = Activity::query()
        ->where('subject_type', AttendanceSession::class)
        ->where('subject_id', $session->id)
        ->where('event', 'deleted')
        ->latest('id')
        ->firstOrFail();

    expect($activity->getExtraProperty('reason'))->toBe('Duplicate entry.');
});

test('presence shows working, away and offline employees', function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-16 12:00:00'));

    $working = adminEmployee('Working');
    $away = adminEmployee('Away');
    adminEmployee('Offline');
    Employee::factory()->create(['name' => 'Inactive', 'status' => EmployeeStatus::Inactive]);

    $workingSession = adminSessionFor($working, '2026-11-16 09:00:00', null, [
        'status' => AttendanceStatus::Open,
        'review_status' => AttendanceReviewStatus::Ok,
    ]);
    $awaySession = adminSessionFor($away, '2026-11-16 09:00:00', null, [
        'status' => AttendanceStatus::Open,
        'review_status' => AttendanceReviewStatus::Ok,
    ]);
    AttendanceBreak::factory()->open()->create([
        'session_id' => $awaySession->id,
        'started_at' => adminAt('2026-11-16 11:00:00')->utc(),
    ]);

    $this->actingAsRole(Role::Owner);

    $page = $this->get(route('attendance.presence.index'))->assertOk()->viewData('page');
    $rows = collect($page['props']['presence']);

    expect($rows)->toHaveCount(3)
        ->and($rows->firstWhere('name', 'Working')['state'])->toBe('working')
        ->and($rows->firstWhere('name', 'Working')['todayMinutes'])->toBe(180)
        ->and($rows->firstWhere('name', 'Away')['state'])->toBe('away')
        ->and($rows->firstWhere('name', 'Away')['todayMinutes'])->toBe(120)
        ->and($rows->firstWhere('name', 'Offline')['state'])->toBe('offline')
        ->and($rows->firstWhere('name', 'Offline')['todayMinutes'])->toBe(0)
        ->and($workingSession->isOpen())->toBeTrue();
});

test('the correction inbox approves and rejects requests', function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-17 09:00:00'));

    $employee = adminEmployee('Correction');
    $first = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $second = adminSessionFor($employee, '2026-11-15 09:00:00', '2026-11-15 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);

    $approve = CorrectionRequest::factory()->create([
        'session_id' => $first->id,
        'employee_id' => $employee->id,
        'proposed_ended_at' => adminAt('2026-11-16 18:30:00')->utc(),
    ]);
    $reject = CorrectionRequest::factory()->create([
        'session_id' => $second->id,
        'employee_id' => $employee->id,
        'proposed_ended_at' => adminAt('2026-11-15 18:00:00')->utc(),
    ]);

    $owner = $this->actingAsRole(Role::Owner);

    $this->get(route('attendance.corrections.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('attendance/Corrections')->has('requests', 2));

    $this->patch(route('attendance.corrections.approve', $approve), ['reason' => 'Time confirmed by client.'])
        ->assertStatus(303);

    $first->refresh();
    $approve->refresh();

    expect($first->ended_at?->toDateTimeString())->toBe('2026-11-16 17:30:00')
        ->and($first->review_status)->toBe(AttendanceReviewStatus::Approved)
        ->and($approve->status)->toBe(CorrectionStatus::Approved)
        ->and($approve->decided_by)->toBe($owner->id)
        ->and($approve->decided_at)->not->toBeNull();

    $this->patch(route('attendance.corrections.reject', $reject), ['reason' => 'No evidence.'])
        ->assertStatus(303);

    $second->refresh();
    $reject->refresh();

    expect($second->ended_at?->toDateTimeString())->toBe('2026-11-15 16:00:00')
        ->and($second->review_status)->toBe(AttendanceReviewStatus::NeedsReview)
        ->and($reject->status)->toBe(CorrectionStatus::Rejected);

    $reason = Activity::query()
        ->where('subject_type', CorrectionRequest::class)
        ->where('subject_id', $approve->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail()
        ->getExtraProperty('reason');

    expect($reason)->toBe('Time confirmed by client.');
});

test('a decided correction cannot be decided twice', function () {
    $employee = adminEmployee('Twice');
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $request = CorrectionRequest::factory()->create([
        'session_id' => $session->id,
        'employee_id' => $employee->id,
        'proposed_ended_at' => adminAt('2026-11-16 18:00:00')->utc(),
    ]);
    $this->actingAsRole(Role::Owner);

    $this->patch(route('attendance.corrections.reject', $request), ['reason' => 'First.'])
        ->assertStatus(303);
    $this->patch(route('attendance.corrections.reject', $request), ['reason' => 'Second.'])
        ->assertSessionHasErrors('status');

    expect($request->refresh()->status)->toBe(CorrectionStatus::Rejected);
});

test('the owner edits attendance settings and the change is audited', function () {
    $owner = $this->actingAsRole(Role::Owner);

    $this->get(route('attendance.settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('attendance/Settings')
            ->where('settings.autoCloseTime', '23:59')
            ->where('settings.selfCorrectionEnabled', true));

    $this->patch(route('attendance.settings.update'), [
        'auto_close_time' => '22:30',
        'paid_break_minutes' => 15,
        'self_correction_enabled' => false,
        'self_correction_hours' => 12,
    ])->assertRedirect(route('attendance.settings.edit'))->assertStatus(303);

    $settings = AttendanceSetting::current();

    expect($settings->auto_close_time)->toBe('22:30:00')
        ->and($settings->paid_break_minutes)->toBe(15)
        ->and($settings->self_correction_enabled)->toBeFalse()
        ->and($settings->self_correction_hours)->toBe(12);

    $activity = Activity::query()
        ->where('subject_type', AttendanceSetting::class)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    expect($activity->getExtraProperty('reason'))->toBe('Attendance settings updated by the owner')
        ->and($activity->causer_id)->toBe($owner->id);
});

test('attendance settings reject a malformed time and out-of-range numbers', function () {
    $this->actingAsRole(Role::Owner);

    $this->patch(route('attendance.settings.update'), [
        'auto_close_time' => 'late',
        'paid_break_minutes' => -1,
        'self_correction_enabled' => true,
        'self_correction_hours' => 0,
    ])->assertSessionHasErrors(['auto_close_time', 'paid_break_minutes', 'self_correction_hours']);
});

test('deleting a session rejects its pending correction requests', function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-17 09:00:00'));

    $employee = adminEmployee('Deleted');
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $request = CorrectionRequest::factory()->create([
        'session_id' => $session->id,
        'employee_id' => $employee->id,
        'proposed_ended_at' => adminAt('2026-11-16 18:30:00')->utc(),
    ]);
    $this->actingAsRole(Role::Owner);

    $this->delete(route('attendance.sessions.destroy', $session), ['reason' => 'Duplicate entry.'])
        ->assertStatus(303);

    $request->refresh();

    expect($request->status)->toBe(CorrectionStatus::Rejected)
        ->and($request->decided_at)->not->toBeNull()
        ->and(CorrectionRequest::query()->pending()->count())->toBe(0);
});

test('editing the end of a session rejects its stale pending correction', function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-17 09:00:00'));

    $employee = adminEmployee('Edited');
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $request = CorrectionRequest::factory()->create([
        'session_id' => $session->id,
        'employee_id' => $employee->id,
        'proposed_ended_at' => adminAt('2026-11-16 18:30:00')->utc(),
    ]);
    $this->actingAsRole(Role::Owner);

    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($employee, [
        'ended_at' => '2026-11-16T17:45',
        'reason' => 'Checked with the employee.',
    ]))->assertSessionHasNoErrors();

    expect($request->refresh()->status)->toBe(CorrectionStatus::Rejected)
        ->and($session->refresh()->ended_at?->toDateTimeString())->toBe('2026-11-16 16:45:00');
});

test('editing only the report leaves a pending correction alone', function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-17 09:00:00'));

    $employee = adminEmployee('Report');
    $session = adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 17:00:00', [
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $request = CorrectionRequest::factory()->create([
        'session_id' => $session->id,
        'employee_id' => $employee->id,
        'proposed_ended_at' => adminAt('2026-11-16 18:30:00')->utc(),
    ]);
    $this->actingAsRole(Role::Owner);

    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($employee, [
        'ended_at' => '2026-11-16T17:00',
        'report' => 'A better report.',
        'reason' => 'Report typo.',
    ]))->assertSessionHasNoErrors();

    expect($request->refresh()->status)->toBe(CorrectionStatus::Pending);
});

test('the presence page runs the same number of queries however many employees there are', function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-16 12:00:00'));
    $this->actingAsRole(Role::Owner);

    $queriesFor = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('attendance.presence.index'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    foreach (range(1, 2) as $number) {
        $employee = adminEmployee('First '.$number);
        adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 11:00:00');
    }

    $queriesFor(); // warm caches such as the settings row
    $few = $queriesFor();

    foreach (range(1, 8) as $number) {
        $employee = adminEmployee('More '.$number);
        adminSessionFor($employee, '2026-11-16 09:00:00', '2026-11-16 11:00:00');
    }

    expect($queriesFor())->toBe($few);
});

test('saving only a report keeps the session times and the pending correction', function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-17 09:00:00'));

    $employee = adminEmployee('Seconds');
    $session = AttendanceSession::factory()->create([
        'employee_id' => $employee->id,
        'started_at' => adminAt('2026-11-16 09:03:27')->utc(),
        'ended_at' => adminAt('2026-11-16 17:10:41')->utc(),
        'status' => AttendanceStatus::AutoClosed,
        'review_status' => AttendanceReviewStatus::NeedsReview,
    ]);
    $request = CorrectionRequest::factory()->create([
        'session_id' => $session->id,
        'employee_id' => $employee->id,
        'proposed_ended_at' => adminAt('2026-11-16 18:30:00')->utc(),
    ]);
    $this->actingAsRole(Role::Owner);

    // The form shows and resubmits times to the minute only.
    $this->patch(route('attendance.sessions.update', $session), adminSessionPayload($employee, [
        'started_at' => '2026-11-16T09:03',
        'ended_at' => '2026-11-16T17:10',
        'report' => 'Added later by the owner.',
        'reason' => 'Report added.',
    ]))->assertSessionHasNoErrors();

    $session->refresh();

    expect($session->started_at->format('H:i:s'))->toBe('08:03:27')
        ->and($session->ended_at?->format('H:i:s'))->toBe('16:10:41')
        ->and($session->report)->toBe('Added later by the owner.')
        ->and($request->refresh()->status)->toBe(CorrectionStatus::Pending);
});

test('clearing every work day is refused', function () {
    $employee = Employee::factory()->create();
    $this->actingAsRole(Role::Owner);

    $this->patch(route('employees.update', $employee), [
        'name' => $employee->name,
        'work_days' => [],
    ])->assertSessionHasErrors('work_days');
});

test('a manual session cannot start or end in the future', function () {
    CarbonImmutable::setTestNow(adminAt('2026-11-16 12:00:00'));
    $employee = Employee::factory()->create();
    $this->actingAsRole(Role::Owner);

    $this->post(route('attendance.sessions.store'), adminSessionPayload($employee, [
        'started_at' => '2026-11-17T09:00',
        'ended_at' => '2026-11-17T17:00',
    ]))->assertSessionHasErrors(['started_at', 'ended_at']);

    $this->post(route('attendance.sessions.store'), adminSessionPayload($employee, [
        'started_at' => '2026-11-16T09:00',
        'ended_at' => '2026-11-16T12:00',
    ]))->assertSessionHasNoErrors();

    expect(AttendanceSession::query()->count())->toBe(1);
});
