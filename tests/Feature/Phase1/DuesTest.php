<?php

use App\Actions\Dues\CancelDue;
use App\Actions\Dues\CancelOpenFutureDues;
use App\Actions\Dues\GenerateDues;
use App\Enums\DueKind;
use App\Enums\DueStatus;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Office;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
});

/**
 * @return array<string, mixed>
 */
function manualDuePayload(array $overrides = []): array
{
    return [
        'direction' => 'out',
        'kind' => DueKind::Expense->value,
        'due_on' => '2026-03-01',
        'amount_cents' => 123_450,
        'description' => '  Office rent  ',
        ...$overrides,
    ];
}

/**
 * @return array<string, mixed>
 */
function duesContractPayload(Client $client, array $overrides = []): array
{
    return [
        'client_id' => $client->id,
        'amount_cents' => 4_500_000,
        'cycle' => 'monthly',
        'starts_on' => '2026-01-15',
        'ends_on' => null,
        'auto_renew' => true,
        'notes' => null,
        ...$overrides,
    ];
}

function dueFor(Contract $contract, string $dueOn, array $overrides = []): Due
{
    return Due::factory()->create([
        'contract_id' => $contract->id,
        'client_id' => $contract->client_id,
        'period' => $dueOn,
        'due_on' => $dueOn,
        'kind' => DueKind::Saas,
        'direction' => $contract->direction,
        'amount_due_cents' => $contract->amount_cents,
        ...$overrides,
    ]);
}

test('guests are redirected from due actions', function () {
    $due = Due::factory()->create();

    $this->post(route('dues.store', $due->client_id), manualDuePayload())
        ->assertRedirect(route('login'));
    $this->patch(route('dues.postpone', $due), [
        'new_due_on' => '2026-03-01',
        'reason' => 'Late.',
    ])->assertRedirect(route('login'));
    $this->patch(route('dues.cancel', $due), ['reason' => 'No longer owed.'])
        ->assertRedirect(route('login'));
});

test('dues are generated from the anchored cycle for the next thirty days only', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');

    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
        'amount_cents' => 4_500_000,
        'cycle' => 'monthly',
        'starts_on' => '2026-01-31',
        'ends_on' => null,
    ]);

    $report = app(GenerateDues::class)->forContract($contract);

    expect($report->created)->toBe(1)
        ->and($report->skipped)->toBe(0)
        ->and($report->contractsTouched())->toBe(1);

    $due = Due::query()->sole();

    expect($due->period->toDateString())->toBe('2026-02-28')
        ->and($due->due_on->toDateString())->toBe('2026-02-28')
        ->and($due->amount_due_cents)->toBe(4_500_000)
        ->and($due->amount_paid_cents)->toBe(0)
        ->and($due->status)->toBe(DueStatus::Pending)
        ->and($due->client_id)->toBe($client->id)
        ->and($due->kind)->toBe(DueKind::Saas);

    $second = app(GenerateDues::class)->forContract($contract);

    expect($second->created)->toBe(0)
        ->and($second->skipped)->toBe(1)
        ->and(Due::query()->count())->toBe(1);
});

test('generation skips paused ended and fully past contracts but respects ends on', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');

    $client = Client::factory()->create();
    $generate = app(GenerateDues::class);

    $paused = Contract::factory()->create([
        'client_id' => $client->id,
        'status' => 'paused',
        'starts_on' => '2026-01-15',
    ]);
    $ended = Contract::factory()->create([
        'client_id' => $client->id,
        'ends_on' => '2026-01-31',
        'starts_on' => '2025-12-15',
        'auto_renew' => false,
    ]);
    $endingSoon = Contract::factory()->create([
        'client_id' => $client->id,
        'ends_on' => '2026-02-20',
        'starts_on' => '2026-01-15',
        'cycle' => 'monthly',
        'auto_renew' => false,
    ]);

    expect($generate->forContract($paused)->created)->toBe(0)
        ->and($generate->forContract($ended)->created)->toBe(0)
        ->and($generate->forContract($endingSoon)->created)->toBe(1);

    expect(Due::query()->sole()->due_on->toDateString())->toBe('2026-02-15');
});

test('creating a contract generates its first dues immediately', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');

    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();

    $this->post(route('contracts.store'), duesContractPayload($client))
        ->assertStatus(303);

    $contract = Contract::query()->sole();

    expect($contract->dues()->count())->toBe(1)
        ->and($contract->dues()->sole()->due_on->toDateString())->toBe('2026-02-15');
});

test('pausing a contract cancels only unpaid future dues and records the reason', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');

    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
    ]);

    $past = dueFor($contract, '2026-01-10');
    $future = dueFor($contract, '2026-02-15');
    $futurePartial = dueFor($contract, '2026-03-15', [
        'status' => DueStatus::Partial,
        'amount_paid_cents' => 100_000,
    ]);
    $futurePaid = dueFor($contract, '2026-04-15', ['status' => DueStatus::Paid]);
    $futureCanceled = dueFor($contract, '2026-05-15', ['status' => DueStatus::Canceled]);

    $this->patch(route('contracts.status', $contract), [
        'status' => 'paused',
        'reason' => 'Client is restructuring.',
    ])->assertStatus(303);

    expect($contract->refresh()->status->value)->toBe('paused')
        ->and($past->refresh()->status)->toBe(DueStatus::Pending)
        ->and($future->refresh()->status)->toBe(DueStatus::Canceled)
        ->and($future->canceled_reason)->toBe('Client is restructuring.')
        ->and($futurePartial->refresh()->status)->toBe(DueStatus::Partial)
        ->and($futurePartial->canceled_reason)->toBeNull()
        ->and($futurePaid->refresh()->status)->toBe(DueStatus::Paid)
        ->and($futureCanceled->refresh()->canceled_reason)->toBeNull();

    $activity = Activity::query()
        ->where('subject_type', Due::class)
        ->where('subject_id', $future->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    expect($activity->getExtraProperty('reason'))->toBe('Client is restructuring.');
});

test('a manual due can be created without a contract', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();

    $this->post(route('dues.store', $client), manualDuePayload())
        ->assertStatus(303);

    $due = Due::query()->sole();

    expect($due->contract_id)->toBeNull()
        ->and($due->client_id)->toBe($client->id)
        ->and($due->direction->value)->toBe('out')
        ->and($due->kind)->toBe(DueKind::Expense)
        ->and($due->period->toDateString())->toBe('2026-03-01')
        ->and($due->due_on->toDateString())->toBe('2026-03-01')
        ->and($due->amount_due_cents)->toBe(123_450)
        ->and($due->description)->toBe('Office rent')
        ->and($due->status)->toBe(DueStatus::Pending);
});

test('manual dues reject invalid amounts, and any account manager may add one', function () {
    $this->actingAsRole(Role::AccountManager, ['office_id' => Office::factory()->create()->id]);
    $client = Client::factory()->create();

    $this->post(route('dues.store', $client), manualDuePayload([
        'amount_cents' => 0,
        'kind' => 'nope',
    ]))->assertSessionHasErrors(['amount_cents', 'kind']);

    expect(Due::query()->count())->toBe(0);

    $this->post(route('dues.store', $client), manualDuePayload())
        ->assertStatus(303);

    expect(Due::query()->count())->toBe(1);
});

test('postponing a due records history and requires a future date', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');

    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
    ]);
    $due = dueFor($contract, '2026-02-10');

    $this->patch(route('dues.postpone', $due), [
        'new_due_on' => '2026-01-20',
        'reason' => 'Too early.',
    ])->assertSessionHasErrors('new_due_on');

    $this->patch(route('dues.postpone', $due), [
        'new_due_on' => '2026-02-20',
        'reason' => '  Client asked for more time.  ',
    ])->assertStatus(303);

    $due->refresh();
    $history = $due->postponements()->sole();

    expect($due->due_on->toDateString())->toBe('2026-02-20')
        ->and($history->old_due_on->toDateString())->toBe('2026-02-10')
        ->and($history->new_due_on->toDateString())->toBe('2026-02-20')
        ->and($history->reason)->toBe('Client asked for more time.')
        ->and($history->user_id)->toBe($owner->id);

    $activity = Activity::query()
        ->where('subject_type', Due::class)
        ->where('subject_id', $due->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    expect($activity->getExtraProperty('reason'))->toBe('Client asked for more time.');
});

test('canceling a due stores the reason and is audited', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
    ]);
    $due = dueFor($contract, '2026-02-15');

    $this->patch(route('dues.cancel', $due), ['reason' => 'Invoice issued in error.'])
        ->assertStatus(303);

    $due->refresh();

    expect($due->status)->toBe(DueStatus::Canceled)
        ->and($due->canceled_reason)->toBe('Invoice issued in error.');

    $activity = Activity::query()
        ->where('subject_type', Due::class)
        ->where('subject_id', $due->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    expect($activity->getExtraProperty('reason'))->toBe('Invoice issued in error.');
});

test('due actions follow the role, not the office', function () {
    $due = dueFor(Contract::factory()->create(['client_id' => Client::factory()->create()->id]), '2026-02-15');
    $cost = Due::factory()->forSupplier(Supplier::factory()->create())->create();

    // Dues are company-wide: an office restriction does not hide one.
    $this->actingAsRole(Role::Finance, ['office_id' => Office::factory()->create()->id]);
    $this->patch(route('dues.cancel', $due), ['reason' => 'Valid.'])
        ->assertStatus(303);

    // Account managers deal with clients only, never with costs.
    $this->actingAsRole(Role::AccountManager);
    $this->patch(route('dues.cancel', $cost), ['reason' => 'No.'])
        ->assertForbidden();
});

test('client and contract pages list dues in their scopes', function () {
    $office = Office::factory()->create();
    $this->actingAsRole(Role::AccountManager, ['office_id' => $office->id]);
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
    ]);
    $pending = dueFor($contract, '2026-02-15');
    $partial = dueFor($contract, '2026-03-15', [
        'status' => DueStatus::Partial,
        'amount_paid_cents' => 100_000,
    ]);
    $paid = dueFor($contract, '2026-04-15', ['status' => DueStatus::Paid]);

    $this->get(route('clients.show', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/Show')
            ->has('billing.openDues', 2)
            ->where('billing.openDues.0.id', $pending->id)
            ->where('billing.openDues.1.id', $partial->id)
            ->where('billing.canCreateDue', true));

    $this->get(route('contracts.show', $contract))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('contracts/Show')
            ->has('dues', 3)
            ->where('dues.0.id', $pending->id)
            ->where('dues.2.id', $paid->id));
});

test('the dues generate command logs a report', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');

    $client = Client::factory()->create();
    Contract::factory()->create([
        'client_id' => $client->id,
        'starts_on' => '2026-01-15',
        'cycle' => 'monthly',
    ]);

    $this->artisan('dues:generate')
        ->expectsOutputToContain('Created 1 dues for 1 contracts')
        ->assertSuccessful();
});

test('dues cannot be permanently deleted', function () {
    $due = Due::factory()->create();

    expect(fn () => $due->forceDelete())->toThrow(LogicException::class)
        ->and(Due::query()->whereKey($due->id)->exists())->toBeTrue();
});

test('SRS scenario 5: a postponed due shows its history with old date, new date, reason, user and time', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');
    $office = Office::factory()->create();
    $manager = User::factory()->accountManager()->forOffice($office->id)->create(['name' => 'Amine']);
    $client = Client::factory()->create();
    $due = Due::factory()->forClient($client)->create(['due_on' => '2026-02-10', 'period' => '2026-02-10']);

    $this->actingAs($manager);
    $this->patch(route('dues.postpone', $due), ['new_due_on' => '2026-02-20', 'reason' => 'Client asked for more time.']);
    CarbonImmutable::setTestNow('2026-02-02 09:30:00');
    $this->patch(route('dues.postpone', $due), ['new_due_on' => '2026-02-25', 'reason' => 'Waiting on the bank.']);

    $this->get(route('clients.show', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('billing.openDues.0.postponements', 2)
            ->where('billing.openDues.0.postponements.0.oldDueOn', '2026-02-10')
            ->where('billing.openDues.0.postponements.0.newDueOn', '2026-02-20')
            ->where('billing.openDues.0.postponements.0.reason', 'Client asked for more time.')
            ->where('billing.openDues.0.postponements.0.userName', 'Amine')
            ->where('billing.openDues.0.postponements.0.at', fn ($at) => str_starts_with((string) $at, '2026-02-01'))
            ->where('billing.openDues.0.postponements.1.oldDueOn', '2026-02-20')
            ->where('billing.openDues.0.postponements.1.newDueOn', '2026-02-25'));

    $this->get(route('dues.index', ['tab' => 'month']))
        ->assertInertia(fn (Assert $page) => $page->has('dues.data.0.postponements', 2));
});

test('resuming a paused contract brings back the dues the pause canceled', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
        'cycle' => 'monthly',
        'starts_on' => '2026-01-15',
        'amount_cents' => 1_000_000,
    ]);
    app(GenerateDues::class)->forContract($contract);
    $manuallyCanceled = dueFor($contract, '2026-02-20', ['status' => DueStatus::Canceled, 'canceled_reason' => 'Waived']);

    $this->patch(route('contracts.status', $contract), ['status' => 'paused', 'reason' => 'Break'])->assertStatus(303);
    expect(Due::query()->where('contract_id', $contract->id)->where('canceled_by_contract', true)->count())->toBe(1);

    // The amount changes while paused: revived dues use the current amount.
    $contract->update(['amount_cents' => 1_200_000]);
    $this->patch(route('contracts.status', $contract), ['status' => 'active'])->assertStatus(303);

    $revived = Due::query()->where('contract_id', $contract->id)->whereDate('due_on', '2026-02-15')->sole();
    expect($revived->status)->toBe(DueStatus::Pending)
        ->and($revived->amount_due_cents)->toBe(1_200_000)
        ->and($revived->canceled_reason)->toBeNull()
        ->and($revived->canceled_by_contract)->toBeFalse()
        ->and($manuallyCanceled->refresh()->status)->toBe(DueStatus::Canceled);

    app(GenerateDues::class)->handle();
    expect(Due::query()->where('contract_id', $contract->id)->whereDate('due_on', '2026-02-15')->count())->toBe(1);
});

test('editing the schedule of a contract replaces its unpaid future dues', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
        'cycle' => 'monthly',
        'starts_on' => '2026-01-15',
        'amount_cents' => 1_000_000,
        'ends_on' => null,
    ]);
    app(GenerateDues::class)->forContract($contract);
    $original = Due::query()->where('contract_id', $contract->id)->sole();
    expect($original->due_on->toDateString())->toBe('2026-02-15');

    // Ending the contract before that due cancels it.
    $this->patch(route('contracts.update', $contract), duesContractPayload($client, [
        'starts_on' => '2026-01-15',
        'ends_on' => '2026-02-10',
    ]))->assertSessionHasNoErrors();

    expect($original->refresh()->status)->toBe(DueStatus::Canceled)
        ->and($original->canceled_by_contract)->toBeTrue();

    // Raising only the amount touches nothing that already exists (FR-CON-04).
    $this->patch(route('contracts.update', $contract), duesContractPayload($client, [
        'starts_on' => '2026-01-15',
        'ends_on' => null,
        'amount_cents' => 2_000_000,
    ]))->assertSessionHasNoErrors();
    expect($original->refresh()->status)->toBe(DueStatus::Pending)
        ->and($original->amount_due_cents)->toBe(2_000_000);

    $this->patch(route('contracts.update', $contract), duesContractPayload($client, [
        'starts_on' => '2026-01-15',
        'ends_on' => null,
        'amount_cents' => 3_000_000,
    ]))->assertSessionHasNoErrors();
    expect($original->refresh()->amount_due_cents)->toBe(2_000_000);
});

test('a due part-paid cannot be canceled by changing its contract', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');
    $client = Client::factory()->create();
    $contract = Contract::factory()->create(['client_id' => $client->id]);
    $partial = dueFor($contract, '2026-03-15', ['status' => DueStatus::Partial, 'amount_paid_cents' => 100_000]);

    app(CancelOpenFutureDues::class)->handle($contract, 'Contract ended');

    expect($partial->refresh()->status)->toBe(DueStatus::Partial);
});

test('generation includes a due that falls exactly thirty days ahead', function () {
    CarbonImmutable::setTestNow('2026-11-14 09:00:00');
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
        'cycle' => 'monthly',
        'starts_on' => '2026-06-14',
    ]);

    $report = app(GenerateDues::class)->forContract($contract);

    expect(Due::query()->where('contract_id', $contract->id)->pluck('due_on')->map->toDateString()->all())
        ->toBe(['2026-11-14', '2026-12-14'])
        ->and($report->created)->toBe(2);
});

test('trashed clients stop generating dues and cannot be deleted while they owe or contract', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
        'cycle' => 'monthly',
        'starts_on' => '2026-01-15',
    ]);

    $this->delete(route('clients.destroy', $client))->assertSessionHas('error');
    expect($client->refresh()->trashed())->toBeFalse();

    $contract->update(['status' => 'canceled']);
    $client->dues()->update(['status' => DueStatus::Canceled]);
    $this->delete(route('clients.destroy', $client))->assertSessionHas('success');
    expect(Client::withTrashed()->find($client->id)->trashed())->toBeTrue();

    $contract->update(['status' => 'active']);
    $report = app(GenerateDues::class)->handle();

    expect($report->created)->toBe(0)
        ->and(app(GenerateDues::class)->forContract($contract->refresh())->created)->toBe(0);
});

test('a one-time contract dated in the past gets its overdue due exactly once', function () {
    CarbonImmutable::setTestNow('2026-03-11 10:00:00');
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
        'cycle' => 'once',
        'starts_on' => '2026-03-01',
        'amount_cents' => 750_000,
    ]);
    $generate = app(GenerateDues::class);

    expect($generate->forContract($contract)->created)->toBe(1)
        ->and($generate->forContract($contract)->created)->toBe(0)
        ->and($generate->handle()->created)->toBe(0);

    $due = Due::query()->where('contract_id', $contract->id)->sole();
    expect($due->due_on->toDateString())->toBe('2026-03-01')
        ->and($due->amount_due_cents)->toBe(750_000)
        ->and($due->isOverdue())->toBeTrue();
});

test('a contract that does not auto-renew bills until its end date, or for one cycle without one', function () {
    CarbonImmutable::setTestNow('2026-01-15 12:00:00');
    $client = Client::factory()->create();
    $make = fn (array $attributes) => Contract::factory()->create([
        'client_id' => $client->id,
        'cycle' => 'monthly',
        'starts_on' => '2026-01-15',
        ...$attributes,
    ]);
    $generate = app(GenerateDues::class);

    $renewing = $make(['auto_renew' => true, 'ends_on' => null]);
    $oneTerm = $make(['auto_renew' => false, 'ends_on' => null]);
    $dated = $make(['auto_renew' => false, 'ends_on' => '2026-02-20']);

    // On its start date every contract bills its first period.
    expect($generate->forContract($renewing)->created)->toBe(1)
        ->and($generate->forContract($oneTerm)->created)->toBe(1)
        ->and($generate->forContract($dated)->created)->toBe(1);

    // Mid-February: the renewing and the dated contract bill 15 Feb. The one-cycle term is over.
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');
    expect($generate->forContract($renewing)->created)->toBe(1)
        ->and($generate->forContract($oneTerm)->created)->toBe(0)
        ->and($generate->forContract($dated)->created)->toBe(1);

    // March: only the contract that renews keeps billing.
    CarbonImmutable::setTestNow('2026-03-01 12:00:00');
    expect($generate->forContract($renewing)->created)->toBe(1)
        ->and($generate->forContract($oneTerm)->created)->toBe(0)
        ->and($generate->forContract($dated)->created)->toBe(0);
});

test('a non-renewing contract that has run its term shows up under Needs attention', function () {
    CarbonImmutable::setTestNow('2026-03-01 12:00:00');
    $client = Client::factory()->create();
    $contract = Contract::factory()->create([
        'client_id' => $client->id,
        'cycle' => 'monthly',
        'starts_on' => '2026-01-15',
        'auto_renew' => false,
        'ends_on' => null,
    ]);

    expect(app(GenerateDues::class)->nextScheduledDate($contract))->toBeNull();
});

test('a due with payments on it cannot be canceled', function () {
    CarbonImmutable::setTestNow('2026-02-01 12:00:00');
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $due = Due::factory()->forClient($client)->create([
        'status' => DueStatus::Partial,
        'amount_paid_cents' => 400_000,
        'amount_due_cents' => 1_000_000,
    ]);

    $this->patch(route('dues.cancel', $due), ['reason' => 'Writing it off'])->assertForbidden();

    expect($due->refresh()->status)->toBe(DueStatus::Partial);
    expect(fn () => app(CancelDue::class)->handle($due, 'Writing it off'))
        ->toThrow(ValidationException::class);
});
