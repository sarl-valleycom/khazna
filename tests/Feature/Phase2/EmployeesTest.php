<?php

use App\Enums\Role;
use App\Models\Account;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\Office;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
});

/**
 * @return array<string, mixed>
 */
function employeePayload(array $overrides = []): array
{
    return [
        'name' => 'Karim Benali',
        'phone' => '0550 12 34 56',
        'title' => 'Developer',
        'hire_date' => '2025-01-10',
        ...$overrides,
    ];
}

test('guests are redirected and account managers are refused', function () {
    $employee = Employee::factory()->create();
    $manager = User::factory()->accountManager()->create();

    $this->get(route('employees.index'))->assertRedirect(route('login'));
    $this->get(route('employees.show', $employee))->assertRedirect(route('login'));

    $this->actingAs($manager);
    $this->get(route('employees.index'))->assertForbidden();
    $this->get(route('employees.show', $employee))->assertForbidden();
    $this->post(route('employees.store'), employeePayload())->assertForbidden();
    $this->post(route('employees.salaries.store', $employee), ['amount_cents' => 100, 'effective_from' => '2026-01-01'])->assertForbidden();
});

test('the owner creates an employee with a starting salary that lands in the history table', function () {
    $owner = $this->actingAsRole(Role::Owner);

    $this->post(route('employees.store'), employeePayload(['salary_cents' => 6_000_000, 'salary_from' => '2025-01-10']))
        ->assertSessionHasNoErrors();

    $employee = Employee::query()->sole();
    $row = EmployeeSalary::query()->sole();

    expect($employee->name)->toBe('Karim Benali')
        ->and($row->employee_id)->toBe($employee->id)
        ->and($row->amount_cents)->toBe(6_000_000)
        ->and($row->effective_from->toDateString())->toBe('2025-01-10')
        ->and($row->created_by)->toBe($owner->id);
});

test('finance cannot open, add or change employees, nor set a salary', function () {
    $employee = Employee::factory()->create(['title' => 'Dev']);
    $this->actingAsRole(Role::Finance);

    $this->get(route('employees.index'))->assertForbidden();
    $this->get(route('employees.show', $employee))->assertForbidden();
    $this->post(route('employees.store'), employeePayload())->assertForbidden();
    $this->patch(route('employees.update', $employee), employeePayload(['title' => 'Lead']))->assertForbidden();
    $this->post(route('employees.salaries.store', $employee), ['amount_cents' => 100, 'effective_from' => '2026-01-01'])->assertForbidden();

    expect(Employee::query()->count())->toBe(1)
        ->and($employee->refresh()->title)->toBe('Dev')
        ->and(EmployeeSalary::query()->count())->toBe(0);
});

test('editing a person never touches their salary and a raise only adds a row', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $employee = Employee::factory()->earning(6_000_000, '2025-01-01')->create();

    $this->patch(route('employees.update', $employee), employeePayload(['name' => 'Renamed', 'salary_cents' => 9_900_000, 'salary_from' => '2025-06-01']))
        ->assertSessionHasNoErrors();
    expect(EmployeeSalary::query()->count())->toBe(1);

    $this->post(route('employees.salaries.store', $employee), ['amount_cents' => 7_000_000, 'effective_from' => '2025-07-15'])
        ->assertSessionHasNoErrors();
    // A second row for an existing date is refused: raises are added, never rewritten.
    $this->post(route('employees.salaries.store', $employee), ['amount_cents' => 8_000_000, 'effective_from' => '2025-07-15'])
        ->assertSessionHasErrors('effective_from');

    expect(EmployeeSalary::query()->count())->toBe(2)
        ->and($employee->salaryOn('2025-07-14'))->toBe(6_000_000)
        ->and($employee->salaryOn('2025-07-15'))->toBe(7_000_000);
});

test('the list carries salaries only for people who may see them', function () {
    CarbonImmutable::setTestNow('2026-03-11 10:00:00');
    Employee::factory()->earning(6_000_000)->create(['name' => 'Karim']);

    $this->actingAsRole(Role::Owner);
    $this->get(route('employees.index'))->assertInertia(fn (Assert $page) => $page
        ->component('employees/Index')
        ->where('canSeeSalaries', true)
        ->where('employees.0.currentSalaryCents', 6_000_000)
        ->where('employees.0.employee.name', 'Karim'));
});

test('the owner can grant finance the salary permission, which opens payroll but not the employee pages', function () {
    $employee = Employee::factory()->earning(6_000_000)->create();
    $this->actingAsRole(Role::Finance);

    $this->get(route('payroll.close'))->assertForbidden();

    config()->set('khazna.finance_can_view_salaries', true);

    $this->get(route('payroll.close'))->assertOk();
    $this->get(route('employees.show', $employee))->assertForbidden();
    $this->post(route('employees.salaries.store', $employee), ['amount_cents' => 7_000_000, 'effective_from' => '2026-01-01'])
        ->assertSessionHasNoErrors();
});

test('employees are company-wide: an office-restricted user manages every one of them', function () {
    $other = Employee::factory()->create(['name' => 'Theirs']);
    Employee::factory()->create(['name' => 'Mine']);
    $this->actingAs(User::factory()->owner()->forOffice(Office::factory()->create()->id)->create());

    $this->get(route('employees.index'))->assertInertia(fn (Assert $page) => $page->has('employees', 2));
    $this->get(route('employees.show', $other))->assertOk();
    $this->patch(route('employees.update', $other), employeePayload(['name' => 'Renamed']))->assertSessionHasNoErrors();
    $this->post(route('employees.store'), employeePayload())->assertSessionHasNoErrors();

    expect($other->refresh()->name)->toBe('Renamed')->and(Employee::query()->count())->toBe(3);
});

/**
 * A world with salary figures in every place they could leak from: an employee, a
 * raise, a salary due, a payment and the client and supplier pages beside them.
 */
function salaryWorld(): array
{
    CarbonImmutable::setTestNow('2026-03-11 10:00:00');
    $office = Office::factory()->create();
    $employee = Employee::factory()->earning(7_654_321, '2025-01-01')->create(['name' => 'Samir Haddad']);
    $client = Client::factory()->create(['name' => 'Clientele']);
    Contract::factory()->create(['client_id' => $client->id]);
    Due::factory()->forClient($client)->create(['due_on' => '2026-03-01', 'period' => '2026-03-01']);
    $salaryDue = Due::factory()->forEmployee($employee, '2026-02-01')->create(['due_on' => '2026-03-05', 'amount_due_cents' => 7_654_321]);
    $account = Account::factory()->forOffice($office)->create();
    Supplier::factory()->create();

    return compact('office', 'employee', 'salaryDue', 'account', 'client');
}

/** @return list<string> */
function leakUrls(array $world): array
{
    return [
        route('dues.index'),
        route('dues.index', ['tab' => 'overdue']),
        route('dues.index', ['tab' => 'today']),
        route('dues.index', ['tab' => 'week']),
        route('dues.index', ['tab' => 'month']),
        route('dues.index', ['tab' => 'attention']),
        route('dues.index', ['kind' => 'salary']),
        route('clients.index'),
        route('clients.show', $world['client']),
        route('contracts.index'),
        route('accounts.index'),
        route('accounts.show', $world['account']),
        route('suppliers.index'),
        route('categories.index'),
        route('employees.index'),
        route('employees.show', $world['employee']),
    ];
}

test('LEAK TEST: finance and account managers never receive a salary, a salary key or a salary due', function (Role $role) {
    $world = salaryWorld();
    $user = $role === Role::AccountManager
        ? User::factory()->accountManager()->forOffice($world['office']->id)->create()
        : User::factory()->finance()->create();
    $this->actingAs($user);

    foreach (leakUrls($world) as $url) {
        $response = $this->get($url);

        // Pages a role may not open at all are refused; anything that opens is searched.
        if (! $response->isSuccessful()) {
            expect($response->getStatusCode())->toBeIn([302, 403]);

            continue;
        }

        $content = $response->getContent();

        expect($content)->not->toContain('7654321', $url)
            ->and($content)->not->toContain('76,543.21', $url)
            ->and($content)->not->toContain('base_salary', $url)
            ->and($content)->not->toContain('currentSalary', $url)
            ->and($content)->not->toContain('salaryHistory', $url)
            ->and($content)->not->toContain('effective_from', $url)
            // No JSON key containing "salary" at all (the `view-salaries` ability has a hyphen, so it does not match).
            ->and(preg_match('/&quot;[A-Za-z_]*[Ss]alar[A-Za-z_]*&quot;:/', $content))->toBe(0, $url);
    }

    // Salary dues are not listed, counted or offered as a filter: only the client due is.
    $tabs = collect($this->get(route('dues.index'))->viewData('page')['props']['tabs'])->keyBy('value');
    expect($tabs->pluck('count')->sum())->toBe(1);

    $kinds = collect($this->get(route('dues.index'))->viewData('page')['props']['kinds'])->pluck('value')->all();
    expect($kinds)->not->toContain('salary');
})->with([Role::Finance, Role::AccountManager]);

test('LEAK TEST control: the owner does see the salary everywhere it belongs', function () {
    $world = salaryWorld();
    $this->actingAsRole(Role::Owner);

    expect($this->get(route('employees.index'))->getContent())->toContain('7654321');
    expect($this->get(route('employees.show', $world['employee']))->getContent())->toContain('76,543.21');

    $tabs = collect($this->get(route('dues.index'))->viewData('page')['props']['tabs'])->keyBy('value');
    expect($tabs->pluck('count')->sum())->toBe(2);
});

test('salary changes appear in the audit log for the owner only', function () {
    $employee = Employee::factory()->create();
    $owner = User::factory()->owner()->create();
    $finance = User::factory()->finance()->create();

    $this->actingAs($owner);
    $this->post(route('employees.salaries.store', $employee), ['amount_cents' => 5_500_000, 'effective_from' => '2026-01-01'])->assertSessionHasNoErrors();

    expect(Activity::query()->where('subject_type', EmployeeSalary::class)->where('event', 'created')->count())->toBe(1);
    $this->get(route('audit-log.index'))->assertOk();

    $this->actingAs($finance)->get(route('audit-log.index'))->assertForbidden();
    config()->set('khazna.finance_can_view_salaries', true);
    $this->actingAs($finance)->get(route('audit-log.index'))->assertForbidden();
});
