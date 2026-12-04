<?php

use App\Enums\Role;
use App\Models\Activity;
use App\Models\Due;
use App\Models\DuePostponement;
use App\Models\Office;
use App\Models\Setting;
use App\Models\User;
use App\Support\AlgerianDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected from the admin screens', function () {
    $this->get(route('offices.index'))->assertRedirect(route('login'));
    $this->get(route('users.index'))->assertRedirect(route('login'));
    $this->get(route('settings.edit'))->assertRedirect(route('login'));
    $this->get(route('audit-log.index'))->assertRedirect(route('login'));
});

test('only the owner may open offices, users, settings and audit log', function (Role $role) {
    $this->actingAsRole($role);

    $this->get(route('offices.index'))->assertForbidden();
    $this->get(route('users.index'))->assertForbidden();
    $this->get(route('settings.edit'))->assertForbidden();
    $this->get(route('audit-log.index'))->assertForbidden();
})->with([
    'finance' => [Role::Finance],
    'account manager' => [Role::AccountManager],
]);

test('the owner sees offices with their user counts', function () {
    $this->actingAsRole(Role::Owner);
    $office = Office::factory()->create();
    User::factory()->forOffice($office->id)->create();

    $this->get(route('offices.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Offices')
            ->has('offices', 1)
            ->where('offices.0.id', $office->id)
            ->where('offices.0.usersCount', 1));
});

test('the owner can create and update an office', function () {
    $this->actingAsRole(Role::Owner);

    $this->post(route('offices.store'), [
        'name' => 'Constantine Office',
        'city' => 'Constantine',
        'active' => true,
    ])->assertRedirect(route('offices.index'))->assertStatus(303);

    $office = Office::query()->where('name', 'Constantine Office')->firstOrFail();

    $this->patch(route('offices.update', $office), [
        'name' => 'Constantine Annex',
        'city' => 'Constantine',
        'active' => true,
    ])->assertRedirect(route('offices.index'))->assertStatus(303);

    expect($office->fresh()->name)->toBe('Constantine Annex');
});

test('the last active office cannot be deactivated', function () {
    $this->actingAsRole(Role::Owner);
    $office = Office::factory()->create(['active' => true]);

    $this->patch(route('offices.update', $office), [
        'name' => $office->name,
        'city' => $office->city,
        'active' => false,
    ])->assertSessionHasErrors('active');

    expect($office->fresh()->active)->toBeTrue();
});

test('the user screen lists roles and offices for the owner', function () {
    $owner = $this->actingAsRole(Role::Owner);
    Office::factory()->create();

    $this->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->has('users', 1)
            ->has('offices', 1)
            ->has('roles', 4)
            ->where('users.0.id', $owner->id));
});

test('the owner can create a user with an office and a hashed password', function () {
    $this->actingAsRole(Role::Owner);
    $office = Office::factory()->create();

    $this->post(route('users.store'), [
        'name' => 'New Manager',
        'email' => 'manager@example.test',
        'role' => Role::AccountManager->value,
        'office_id' => $office->id,
        'active' => true,
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
    ])->assertRedirect(route('users.index'))->assertStatus(303);

    $user = User::query()->where('email', 'manager@example.test')->firstOrFail();

    expect($user->office_id)->toBe($office->id)
        ->and($user->role)->toBe(Role::AccountManager)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('correct-horse-battery', $user->password))->toBeTrue();
});

test('the owner cannot deactivate their own account', function () {
    $owner = $this->actingAsRole(Role::Owner);

    $this->patch(route('users.update', $owner), [
        'name' => $owner->name,
        'email' => $owner->email,
        'role' => Role::Owner->value,
        'office_id' => null,
        'active' => false,
    ])->assertSessionHasErrors('active');

    expect($owner->fresh()->active)->toBeTrue();
});

test('the last active owner cannot lose the owner role', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $other = User::factory()->finance()->create();

    $this->patch(route('users.update', $other), [
        'name' => $other->name,
        'email' => $other->email,
        'role' => Role::Finance->value,
        'office_id' => null,
        'active' => true,
    ])->assertRedirect(route('users.index'));

    $this->patch(route('users.update', $owner), [
        'name' => $owner->name,
        'email' => $owner->email,
        'role' => Role::Finance->value,
        'office_id' => null,
        'active' => true,
    ])->assertSessionHasErrors('role');

    expect($owner->fresh()->role)->toBe(Role::Owner);
});

test('the owner can send a password reset link', function () {
    $this->actingAsRole(Role::Owner);
    $user = User::factory()->create();
    Password::shouldReceive('broker->sendResetLink')->once()->andReturn(Password::RESET_LINK_SENT);

    $this->post(route('users.password-reset', $user))
        ->assertRedirect(route('users.index'))
        ->assertStatus(303);
});

test('the owner can set another user password', function () {
    $this->actingAsRole(Role::Owner);
    $user = User::factory()->create();

    $this->put(route('users.password', $user), [
        'password' => 'a-new-strong-pass-1',
        'password_confirmation' => 'a-new-strong-pass-1',
    ])->assertRedirect(route('users.index'))->assertStatus(303);

    expect(Hash::check('a-new-strong-pass-1', $user->fresh()->password))->toBeTrue();
});

test('setting a user password signs them out of every session and forgets their "remember me"', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $user = User::factory()->create(['remember_token' => 'old-remember-token']);
    $other = User::factory()->create();
    $session = fn (string $id, ?User $who) => DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $who?->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->timestamp,
    ]);
    $session('their-phone', $user);
    $session('their-laptop', $user);
    $session('someone-else', $other);
    $session('owner-elsewhere', $owner);

    $this->put(route('users.password', $user), [
        'password' => 'a-new-strong-pass-1',
        'password_confirmation' => 'a-new-strong-pass-1',
    ])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->orderBy('id')->pluck('id')->all())->toBe(['owner-elsewhere', 'someone-else'])
        ->and($user->fresh()->remember_token)->not->toBe('old-remember-token');

    // The owner setting their own password signs out their other sessions, not this one.
    $this->put(route('users.password', $owner), [
        'password' => 'a-new-strong-pass-2',
        'password_confirmation' => 'a-new-strong-pass-2',
    ])->assertSessionHasNoErrors();

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['someone-else']);
    $this->assertAuthenticatedAs($owner);
});

test('non-owners cannot set passwords or delete users', function () {
    $this->actingAsRole(Role::Finance);
    $user = User::factory()->create();

    $this->put(route('users.password', $user), [
        'password' => 'a-new-strong-pass-1',
        'password_confirmation' => 'a-new-strong-pass-1',
    ])->assertForbidden();
    $this->delete(route('users.destroy', $user))->assertForbidden();
});

test('the owner can delete a user but not themselves', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $user = User::factory()->create();

    $this->delete(route('users.destroy', $user))->assertRedirect(route('users.index'));
    $this->assertDatabaseMissing('users', ['id' => $user->id]);

    $this->delete(route('users.destroy', $owner))->assertForbidden();
    $this->assertDatabaseHas('users', ['id' => $owner->id]);
});

test('a user that other records still depend on is not deleted', function () {
    $this->actingAsRole(Role::Owner);
    $manager = User::factory()->create(['role' => Role::AccountManager]);
    DuePostponement::query()->create([
        'due_id' => Due::factory()->create()->id,
        'old_due_on' => '2026-03-01',
        'new_due_on' => '2026-04-01',
        'reason' => 'Asked for more time.',
        'user_id' => $manager->id,
    ]);

    $this->delete(route('users.destroy', $manager))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('error');

    $this->assertDatabaseHas('users', ['id' => $manager->id]);
});

test('the owner can change settings and the change is audited', function () {
    $this->actingAsRole(Role::Owner);

    $this->get(route('settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Settings')
            ->where('page.weekStart', config('khazna.week_starts_on')));

    $this->patch(route('settings.update'), [
        'week_start' => 'sunday',
        'reminder_template' => 'Hello {client}, {amount} is due on {date}.',
        'currency_label' => 'DA',
        'salary_due_day' => 25,
    ])->assertRedirect(route('settings.edit'))->assertStatus(303);

    expect(Setting::current(Setting::WEEK_START))->toBe('sunday')
        ->and(Setting::current(Setting::SALARY_DUE_DAY))->toBe('25');

    $this->assertDatabaseHas('activity_log', [
        'event' => 'created',
        'subject_type' => Setting::class,
    ]);
});

test('settings validate the week start and salary day', function () {
    $this->actingAsRole(Role::Owner);

    $this->patch(route('settings.update'), [
        'week_start' => 'friday',
        'reminder_template' => '',
        'currency_label' => '',
        'salary_due_day' => 29,
    ])->assertSessionHasErrors(['week_start', 'reminder_template', 'currency_label', 'salary_due_day']);
});

test('the audit log can be filtered by user and entity', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $other = User::factory()->finance()->create(['name' => 'Sara Audit']);

    activity('audit')
        ->causedBy($owner)
        ->performedOn($other)
        ->event('updated')
        ->withProperties(['attributes' => ['name' => 'Sara Audit']])
        ->log('updated');

    $this->get(route('audit-log.index', ['user' => $owner->id, 'entity' => User::class]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/AuditLog')
            ->where('filters.user', $owner->id)
            ->where('filters.entity', User::class)
            ->has('rows', 2)
            ->where('rows.0.causerName', $owner->name));
});

test('the audit log can be filtered by date', function () {
    $this->actingAsRole(Role::Owner);
    $user = User::factory()->create();
    $today = AlgerianDate::today()->toDateString();

    activity('audit')
        ->performedOn($user)
        ->event('updated')
        ->withProperties(['attributes' => ['name' => 'Today']])
        ->log('updated');

    $todayCount = Activity::query()->count();

    $this->get(route('audit-log.index', ['from' => $today, 'to' => $today]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('total', $todayCount));

    $this->get(route('audit-log.index', ['from' => '2000-01-01', 'to' => '2000-01-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('total', 0));
});

test('the users and offices tables page and sort on the server', function () {
    $owner = $this->actingAsRole(Role::Owner, ['name' => 'Aaron Owner']);
    foreach (range(1, 11) as $n) {
        User::factory()->create(['name' => sprintf('User %02d', $n)]);
        Office::factory()->create(['name' => sprintf('Office %02d', $n)]);
    }

    $props = fn (string $url) => $this->get($url)->assertOk()->viewData('page')['props'];

    $users = $props('/users');
    expect($users['users'])->toHaveCount(10)
        ->and($users['total'])->toBe(12)
        ->and([$users['page'], $users['perPage'], $users['sort'], $users['direction']])->toBe([1, 10, 'name', 'asc'])
        ->and($users['users'][0]['id'])->toBe($owner->id)
        // The office picker still lists every office, not one page of them.
        ->and($users['offices'])->toHaveCount(11);

    expect(collect($props('/users?page=2')['users'])->pluck('name')->all())->toBe(['User 10', 'User 11'])
        ->and($props('/users?per_page=25')['users'])->toHaveCount(12)
        ->and($props('/users?per_page=7')['perPage'])->toBe(10)
        ->and($props('/users?sort=name&direction=desc')['users'][0]['name'])->toBe('User 11');

    $offices = $props('/offices');
    expect($offices['offices'])->toHaveCount(10)
        ->and($offices['total'])->toBe(11)
        ->and($offices['offices'][0]['name'])->toBe('Office 01')
        ->and(collect($props('/offices?page=2')['offices'])->pluck('name')->all())->toBe(['Office 11'])
        ->and($props('/offices?per_page=50')['offices'])->toHaveCount(11)
        ->and($props('/offices?direction=desc')['offices'][0]['name'])->toBe('Office 11');
});

test('the audit log honours the rows per page the table asks for, 10 by default', function () {
    $owner = $this->actingAsRole(Role::Owner);
    foreach (range(1, 30) as $n) {
        activity('audit')->causedBy($owner)->event('updated')->log('updated');
    }

    $props = fn (string $query) => $this->get('/audit-log'.$query)->assertOk()->viewData('page')['props'];

    expect($props('')['rows'])->toHaveCount(10)
        ->and($props('')['perPage'])->toBe(10)
        ->and($props('?per_page=10')['rows'])->toHaveCount(10)
        ->and($props('?per_page=25')['rows'])->toHaveCount(25)
        ->and($props('?per_page=7')['perPage'])->toBe(10);
});

test('unrestricted users see every office while restricted users see only theirs', function () {
    $first = Office::factory()->create();
    $second = Office::factory()->create();

    $this->actingAsRole(Role::Owner);
    $this->get(route('users.index'))->assertInertia(fn (Assert $page) => $page->has('offices', 2));

    $this->actingAsRole(Role::Finance, ['office_id' => $first->id]);
    $this->get(route('settings.edit'))->assertForbidden();
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->has('offices', 1)
        ->where('offices.0.id', $first->id));
});
