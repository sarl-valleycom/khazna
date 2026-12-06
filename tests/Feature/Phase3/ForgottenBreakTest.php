<?php

use App\Attendance\AttendanceCode;
use App\Enums\AttendanceStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\AttendanceBreak;
use App\Models\AttendanceSession;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Employees check in in the morning but forget to press "Take a break", so
// at check-out they can add the breaks they took, from when to when.

beforeEach(function () {
    AttendanceSetting::current()->update(['paid_break_minutes' => 0]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function breakAt(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'Africa/Algiers');
}

function breakLocal(?CarbonImmutable $moment): ?string
{
    return $moment?->setTimezone('Africa/Algiers')->format('Y-m-d H:i');
}

/** An employee signed in on /work with a session open since $start. */
function breakDay(object $test, string $start): AttendanceSession
{
    $employee = Employee::factory()->create();
    $code = app(AttendanceCode::class)->generate($employee);
    $test->post(route('work.enter'), ['code' => $code])->assertRedirect(route('work.show'));

    return AttendanceSession::factory()->create([
        'employee_id' => $employee->id,
        'started_at' => breakAt($start)->utc(),
        'ended_at' => null,
        'status' => AttendanceStatus::Open,
    ]);
}

/** @return list<array{string, string, string|null}> each break as [from, to, reason] */
function breaksOf(AttendanceSession $session): array
{
    return $session->breaks()->orderBy('started_at')->get()
        ->map(fn (AttendanceBreak $break): array => [breakLocal($break->started_at), breakLocal($break->ended_at), $break->reason])
        ->all();
}

function breakReason(AttendanceSession $session): mixed
{
    return Activity::query()
        ->where('subject_type', AttendanceSession::class)
        ->where('subject_id', $session->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail()
        ->getExtraProperty('reason');
}

test('checking out now, an employee adds the lunch break they forgot to start', function () {
    CarbonImmutable::setTestNow(breakAt('2026-11-23 17:00:00'));
    $session = breakDay($this, '2026-11-23 09:00:00');

    // 8 hours less the 45 minute lunch.
    $this->post(route('work.check-out'), ['breaks' => [['from' => '12:30', 'to' => '13:15', 'reason' => 'lunch']]])
        ->assertSessionHas('success', 'Checked out at 17:00. Worked 7h 15m today.');

    $session->refresh();
    $break = $session->breaks()->sole();

    expect($session->status)->toBe(AttendanceStatus::Closed)
        ->and(breaksOf($session))->toBe([['2026-11-23 12:30', '2026-11-23 13:15', 'lunch']])
        ->and($break->paid)->toBeFalse()
        ->and(breakReason($session))->toBe('Added a break they forgot to start: 12:30 to 13:15 (lunch).');
});

test('a stop time and several breaks can be given together', function () {
    CarbonImmutable::setTestNow(breakAt('2026-11-23 20:00:00'));
    $session = breakDay($this, '2026-11-23 09:00:00');

    $this->post(route('work.check-out'), [
        'ended_at' => '17:00',
        'breaks' => [
            ['from' => '12:00', 'to' => '13:00', 'reason' => 'lunch'],
            // Touching the first one is fine.
            ['from' => '13:00', 'to' => '13:15', 'reason' => 'prayer'],
        ],
    ])->assertSessionHas('success', 'Checked out at 17:00. Worked 6h 45m today.');

    $session->refresh();

    expect(breakLocal($session->ended_at))->toBe('2026-11-23 17:00')
        ->and(breaksOf($session))->toBe([
            ['2026-11-23 12:00', '2026-11-23 13:00', 'lunch'],
            ['2026-11-23 13:00', '2026-11-23 13:15', 'prayer'],
        ])
        ->and(breakReason($session))->toBe(
            'Checked out at 20:00 and said they stopped working at 17:00. '
            .'Added a break they forgot to start: 12:00 to 13:00 (lunch). '
            .'Added a break they forgot to start: 13:00 to 13:15 (prayer).'
        );
});

test('a break outside the working day is refused and nothing is saved', function (string $from, string $to) {
    CarbonImmutable::setTestNow(breakAt('2026-11-23 20:00:00'));
    $session = breakDay($this, '2026-11-23 09:00:00');

    $this->post(route('work.check-out'), [
        'ended_at' => '17:00',
        'breaks' => [['from' => $from, 'to' => $to, 'reason' => 'lunch']],
    ])->assertSessionHas('error', 'A break must be between your check-in at 09:00 and your check-out at 17:00.');

    expect($session->refresh()->isOpen())->toBeTrue()
        ->and($session->breaks()->count())->toBe(0);
})->with([
    'before check-in' => ['08:30', '09:15'],
    'after the stop time' => ['16:45', '17:30'],
    'same start and end' => ['12:00', '12:00'],
]);

test('a break that overlaps another is refused', function () {
    CarbonImmutable::setTestNow(breakAt('2026-11-23 17:00:00'));
    $session = breakDay($this, '2026-11-23 09:00:00');
    AttendanceBreak::factory()->create([
        'session_id' => $session->id,
        'started_at' => breakAt('2026-11-23 12:00:00')->utc(),
        'ended_at' => breakAt('2026-11-23 12:30:00')->utc(),
        'reason' => 'lunch',
    ]);

    // Over the break already recorded.
    $this->post(route('work.check-out'), ['breaks' => [['from' => '12:15', 'to' => '13:00', 'reason' => 'lunch']]])
        ->assertSessionHas('error', 'The break from 12:15 overlaps another break.');

    // Over one given in the same check-out.
    $this->post(route('work.check-out'), ['breaks' => [
        ['from' => '14:00', 'to' => '14:30', 'reason' => 'errand'],
        ['from' => '14:20', 'to' => '14:40', 'reason' => 'prayer'],
    ]])->assertSessionHas('error', 'The break from 14:20 overlaps another break.');

    expect($session->refresh()->isOpen())->toBeTrue()
        ->and($session->breaks()->count())->toBe(1);
});

test('an employee on a break can still add an earlier one they forgot', function () {
    CarbonImmutable::setTestNow(breakAt('2026-11-23 17:00:00'));
    $session = breakDay($this, '2026-11-23 09:00:00');
    AttendanceBreak::factory()->open()->create([
        'session_id' => $session->id,
        'started_at' => breakAt('2026-11-23 16:30:00')->utc(),
        'reason' => 'tea',
    ]);

    // The open break runs until check-out, so it cannot be overlapped either.
    $this->post(route('work.check-out'), ['breaks' => [['from' => '16:45', 'to' => '16:50', 'reason' => 'call']]])
        ->assertSessionHas('error', 'The break from 16:45 overlaps another break.');

    $this->post(route('work.check-out'), ['breaks' => [['from' => '12:30', 'to' => '13:00', 'reason' => 'lunch']]])
        ->assertSessionHas('success', 'Checked out at 17:00. Worked 7h 00m today.');

    expect(breaksOf($session->refresh()))->toBe([
        ['2026-11-23 12:30', '2026-11-23 13:00', 'lunch'],
        ['2026-11-23 16:30', '2026-11-23 17:00', 'tea'],
    ]);
});

test('a night shift break after midnight is read as the next day', function () {
    CarbonImmutable::setTestNow(breakAt('2026-11-24 06:00:00'));
    $session = breakDay($this, '2026-11-23 22:00:00');

    $this->post(route('work.check-out'), ['breaks' => [['from' => '23:45', 'to' => '00:15', 'reason' => 'meal']]])
        ->assertSessionHas('success');

    expect(breaksOf($session->refresh()))->toBe([['2026-11-23 23:45', '2026-11-24 00:15', 'meal']]);
});

test('each break needs a from, a to and a reason, and there are at most five', function () {
    CarbonImmutable::setTestNow(breakAt('2026-11-23 17:00:00'));
    $session = breakDay($this, '2026-11-23 09:00:00');

    $this->post(route('work.check-out'), ['breaks' => [['from' => '12:00', 'to' => '12:30', 'reason' => '']]])
        ->assertSessionHasErrors(['breaks.0.reason' => 'Say why for each break (lunch, prayer...).']);

    $this->post(route('work.check-out'), ['breaks' => [['from' => '', 'to' => '12:30', 'reason' => 'lunch']]])
        ->assertSessionHasErrors(['breaks.0.from' => 'Give the time each break started.']);

    $this->post(route('work.check-out'), ['breaks' => [['from' => 'noon', 'to' => '12:30', 'reason' => 'lunch']]])
        ->assertSessionHas('error', 'Use HH:MM in Algiers time.');

    $six = array_map(fn (int $hour): array => ['from' => sprintf('%02d:00', $hour), 'to' => sprintf('%02d:10', $hour), 'reason' => 'x'], range(10, 15));
    $this->post(route('work.check-out'), ['breaks' => $six])->assertSessionHasErrors('breaks');

    expect($session->refresh()->isOpen())->toBeTrue()
        ->and($session->breaks()->count())->toBe(0);
});

// The owner reads what the employee wrote.

test('the owner sees each break and why, with the report and blockers, on the sessions page', function () {
    CarbonImmutable::setTestNow(breakAt('2026-11-23 18:00:00'));
    $employee = Employee::factory()->create();
    $session = AttendanceSession::factory()->create([
        'employee_id' => $employee->id,
        'started_at' => breakAt('2026-11-23 09:00:00')->utc(),
        'ended_at' => breakAt('2026-11-23 17:00:00')->utc(),
        'status' => AttendanceStatus::Closed,
        'report' => 'Finished the invoices.',
        'blockers' => 'Printer is down.',
    ]);
    foreach ([['15:00', '15:10', 'prayer'], ['12:30', '13:15', 'lunch']] as [$from, $to, $why]) {
        AttendanceBreak::factory()->create([
            'session_id' => $session->id,
            'started_at' => breakAt("2026-11-23 {$from}:00")->utc(),
            'ended_at' => breakAt("2026-11-23 {$to}:00")->utc(),
            'reason' => $why,
        ]);
    }

    $this->actingAsRole(Role::Owner);

    $this->get(route('attendance.sessions.index'))
        ->assertInertia(fn ($page) => $page
            ->where('sessions.0.report', 'Finished the invoices.')
            ->where('sessions.0.blockers', 'Printer is down.')
            ->where('sessions.0.breaks', [
                ['fromLabel' => '12:30', 'toLabel' => '13:15', 'reason' => 'lunch'],
                ['fromLabel' => '15:00', 'toLabel' => '15:10', 'reason' => 'prayer'],
            ]));
});

test('the presence page says why an employee is on a break', function () {
    CarbonImmutable::setTestNow(breakAt('2026-11-23 12:45:00'));
    $employee = Employee::factory()->create(['name' => 'Karim']);
    $session = AttendanceSession::factory()->create([
        'employee_id' => $employee->id,
        'started_at' => breakAt('2026-11-23 09:00:00')->utc(),
        'ended_at' => null,
        'status' => AttendanceStatus::Open,
    ]);
    AttendanceBreak::factory()->open()->create([
        'session_id' => $session->id,
        'started_at' => breakAt('2026-11-23 12:30:00')->utc(),
        'reason' => 'lunch',
    ]);

    $this->actingAsRole(Role::Owner);

    $this->get(route('attendance.presence.index'))
        ->assertInertia(fn ($page) => $page
            ->where('presence.0.state', 'away')
            ->where('presence.0.breakReason', 'lunch'));
});
