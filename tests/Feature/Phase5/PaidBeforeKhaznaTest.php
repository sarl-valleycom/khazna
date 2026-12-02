<?php

use App\Actions\Dues\GenerateDues;
use App\Actions\Ledger\LedgerVerifier;
use App\Actions\Payments\ResolveHistoryAccount;
use App\Enums\AccountType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Enums\PaymentMethod;
use App\Models\Account;
use App\Models\AccountEntry;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Office;
use App\Models\Payment;
use App\Models\User;
use App\Support\Metrics\DashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The day the 31 production contracts were entered.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

/** @return array{office: Office, cash: Account, client: Client, owner: User} */
function historyScenario(): array
{
    $office = Office::factory()->create();
    $cash = Account::factory()->forOffice($office)->create([
        'type' => AccountType::Cash,
        'opening_balance_cents' => 2_000_000,
        'opening_date' => '2026-11-16',
    ]);

    return [
        'office' => $office,
        'cash' => $cash,
        'client' => Client::factory()->create(),
        'owner' => User::factory()->owner()->create(),
    ];
}

function duePayment(Due $due): Payment
{
    return Payment::query()->where('due_id', $due->id)->sole();
}

/** @return array<string, mixed> */
function existingSubscription(Client $client, array $overrides = []): array
{
    return [
        'type' => ContractType::SaasRenewal->value,
        'client_id' => $client->id,
        'supplier_id' => null,
        'category_id' => null,
        'amount_cents' => 750_000,
        'cycle' => Cycle::Yearly->value,
        'starts_on' => '2026-01-02',
        'ends_on' => null,
        'auto_renew' => true,
        'notes' => null,
        'current_period' => 'paid_before_khazna',
        ...$overrides,
    ];
}

test('a due paid before Khazna is settled into the History account and moves no cash', function () {
    ['cash' => $cash, 'client' => $client, 'owner' => $owner] = historyScenario();
    $due = Due::factory()->forClient($client)->create(['amount_due_cents' => 750_000, 'due_on' => '2026-01-02', 'period' => '2026-01-02']);

    $this->actingAs($owner)
        ->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 750_000, 'paid_on' => '2026-01-05', 'notes' => 'Paid in cash in January'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $payment = Payment::query()->sole();
    $history = Account::query()->historical()->sole();

    expect($due->refresh()->status)->toBe(DueStatus::Paid)
        ->and($payment->method)->toBe(PaymentMethod::Historical)
        ->and($payment->account_id)->toBe($history->id)
        ->and($payment->paid_on->toDateString())->toBe('2026-01-05')
        ->and($history->name)->toBe(ResolveHistoryAccount::NAME)
        ->and($history->opening_date->toDateString())->toBe('2000-01-01')
        // Exactly one ledger entry, on the History account; the cash box did not move.
        ->and(AccountEntry::query()->where('source_type', $payment->getMorphClass())->where('source_id', $payment->id)->pluck('account_id')->all())->toBe([$history->id])
        ->and($cash->balanceCents())->toBe(2_000_000)
        ->and(app(LedgerVerifier::class)->run())->toBe([]);
});

test('settling before Khazna cannot exceed what remains, and is for the owner and finance only', function () {
    ['client' => $client, 'owner' => $owner, 'office' => $office] = historyScenario();
    $due = Due::factory()->forClient($client)->create(['amount_due_cents' => 500_000]);

    $this->actingAs($owner)
        ->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 600_000, 'paid_on' => '2026-11-01'])
        ->assertSessionHasErrors('amount_cents');

    $this->actingAs($owner)
        ->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 100_000, 'paid_on' => '2026-12-03'])
        ->assertSessionHasErrors('paid_on');

    $this->actingAs(User::factory()->accountManager()->forOffice($office->id)->create())
        ->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 100_000, 'paid_on' => '2026-11-01'])
        ->assertForbidden();

    $this->actingAs(User::factory()->finance()->create())
        ->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 100_000, 'paid_on' => '2026-11-01'])
        ->assertSessionHasNoErrors();

    expect($due->refresh()->status)->toBe(DueStatus::Partial)
        ->and(Payment::query()->count())->toBe(1);
});

test('an office-restricted user records history into their own office\'s History account', function () {
    ['client' => $client] = historyScenario();
    $other = Office::factory()->create();
    $finance = User::factory()->finance()->forOffice($other->id)->create();
    $due = Due::factory()->forClient($client)->create(['amount_due_cents' => 300_000]);

    $this->actingAs($finance)
        ->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 300_000, 'paid_on' => '2026-10-01'])
        ->assertSessionHasNoErrors();

    expect(Payment::query()->sole()->account->office_id)->toBe($other->id);
});

test('an ordinary payment can neither use the History method nor go into the History account', function () {
    ['client' => $client, 'owner' => $owner, 'cash' => $cash] = historyScenario();
    $due = Due::factory()->forClient($client)->create(['amount_due_cents' => 400_000]);
    $history = app(ResolveHistoryAccount::class)->handle($owner);

    $payload = ['amount_cents' => 100_000, 'paid_on' => '2026-12-01', 'reference' => null, 'notes' => null];

    $this->actingAs($owner)
        ->post("/dues/{$due->id}/payments", [...$payload, 'account_id' => $cash->id, 'method' => PaymentMethod::Historical->value])
        ->assertSessionHasErrors('method');

    $this->actingAs($owner)
        ->post("/dues/{$due->id}/payments", [...$payload, 'account_id' => $history->id, 'method' => PaymentMethod::Cash->value])
        ->assertSessionHasErrors('account_id');

    expect(Payment::query()->count())->toBe(0);
});

test('the History account stays out of balances, pickers and collected money', function () {
    ['client' => $client, 'owner' => $owner, 'cash' => $cash, 'office' => $office] = historyScenario();
    $contract = Contract::factory()->create(['client_id' => $client->id]);
    $due = Due::factory()->forClient($client)->create(['contract_id' => $contract->id, 'amount_due_cents' => 900_000]);

    // Dated this month on purpose: it was still not collected this month.
    $this->actingAs($owner)->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 900_000, 'paid_on' => '2026-12-01']);
    $history = Account::query()->historical()->sole();

    expect((new DashboardMetrics($owner, null))->collectedThisMonth())->toBe(0)
        ->and(collect((new DashboardMetrics($owner, null))->accountBalances())->flatMap(fn (array $group) => $group['accounts'])->pluck('id')->all())->toBe([$cash->id]);

    $this->actingAs($owner)->get('/accounts')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('grandTotalCents', 2_000_000)
            ->where('groups.0.accounts', fn ($accounts) => collect($accounts)->pluck('id')->all() === [$cash->id])
            ->where('historyAccounts.0.id', $history->id)
            ->where('types', fn ($types) => ! collect($types)->pluck('value')->contains(AccountType::Historical->value)));

    $this->actingAs($owner)->get("/contracts/{$contract->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('paymentAccounts', fn ($accounts) => collect($accounts)->pluck('id')->all() === [$cash->id]));

    $this->actingAs($owner)->get('/accounts/transfers')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('accounts', fn ($accounts) => ! collect($accounts)->pluck('id')->contains($history->id)));

    // Nobody can turn it into a real account from the account form.
    $this->actingAs($owner)
        ->patch("/accounts/{$history->id}", ['name' => 'Cash', 'type' => 'cash', 'opening_balance_cents' => 0, 'opening_date' => '2026-01-01', 'active' => true])
        ->assertForbidden();
});

test('reversing a payment made before Khazna reopens the due with an opposite History entry', function () {
    ['client' => $client, 'owner' => $owner] = historyScenario();
    $due = Due::factory()->forClient($client)->create(['amount_due_cents' => 200_000]);
    $this->actingAs($owner)->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 200_000, 'paid_on' => '2026-06-01']);
    $payment = Payment::query()->sole();

    $this->actingAs($owner)
        ->post("/payments/{$payment->id}/reverse", ['reason' => 'It was never paid'])
        ->assertSessionHasNoErrors();

    $history = Account::query()->historical()->sole();

    expect($due->refresh()->status)->toBe(DueStatus::Pending)
        ->and($history->balanceCents())->toBe(0)
        ->and($history->entries()->count())->toBe(2)
        ->and(app(LedgerVerifier::class)->run())->toBe([]);
});

test('a subscription that already exists records its current period as paid before Khazna, then bills on schedule', function () {
    ['client' => $client, 'owner' => $owner, 'cash' => $cash] = historyScenario();

    $this->actingAs($owner)
        ->post('/contracts', existingSubscription($client, ['paid_before_on' => '2026-01-04']))
        ->assertSessionHasNoErrors();

    $contract = Contract::query()->sole();
    $due = $contract->dues()->sole();

    expect($due->period->toDateString())->toBe('2026-01-02')
        ->and($due->status)->toBe(DueStatus::Paid)
        ->and(duePayment($due)->method)->toBe(PaymentMethod::Historical)
        ->and(duePayment($due)->paid_on->toDateString())->toBe('2026-01-04')
        ->and($cash->balanceCents())->toBe(2_000_000);

    // 30 days ahead of 3 Dec reaches 2 Jan 2027: the next renewal appears as an ordinary due.
    app(GenerateDues::class)->handle(CarbonImmutable::parse('2026-12-03', 'Africa/Algiers'));

    expect($contract->dues()->orderBy('period')->get()->map(fn (Due $due) => [$due->period->toDateString(), $due->status])->all())
        ->toBe([['2026-01-02', DueStatus::Paid], ['2027-01-02', DueStatus::Pending]]);
});

test('an existing subscription can also be unpaid or partly paid', function () {
    ['client' => $client, 'owner' => $owner] = historyScenario();

    $this->actingAs($owner)->post('/contracts', existingSubscription($client, ['current_period' => 'unpaid']))->assertSessionHasNoErrors();
    $unpaid = Contract::query()->latest('id')->first()->dues()->sole();

    expect($unpaid->status)->toBe(DueStatus::Pending)
        ->and($unpaid->isOverdue())->toBeTrue()
        ->and(Payment::query()->count())->toBe(0);

    $this->actingAs($owner)->post('/contracts', existingSubscription(Client::factory()->create(), [
        'current_period' => 'partly_paid',
        'paid_before_cents' => 300_000,
    ]))->assertSessionHasNoErrors();
    $partial = Contract::query()->latest('id')->first()->dues()->sole();

    expect($partial->status)->toBe(DueStatus::Partial)
        ->and($partial->amount_paid_cents)->toBe(300_000)
        ->and(duePayment($partial)->paid_on->toDateString())->toBe('2026-01-02');
});

test('existing subscriptions are validated: a started period, a partial amount below the total, no project', function () {
    ['client' => $client, 'owner' => $owner] = historyScenario();

    $this->actingAs($owner)->post('/contracts', existingSubscription($client, ['starts_on' => '2026-12-20']))
        ->assertSessionHasErrors('starts_on');

    $this->actingAs($owner)->post('/contracts', existingSubscription($client, ['current_period' => 'partly_paid']))
        ->assertSessionHasErrors('paid_before_cents');

    $this->actingAs($owner)->post('/contracts', existingSubscription($client, ['current_period' => 'partly_paid', 'paid_before_cents' => 750_000]))
        ->assertSessionHasErrors('paid_before_cents');

    $this->actingAs($owner)->post('/contracts', existingSubscription($client, ['ends_on' => '2026-11-30']))
        ->assertSessionHasErrors('ends_on');

    $this->actingAs($owner)->post('/contracts', existingSubscription($client, [
        'type' => ContractType::CustomProject->value,
        'cycle' => null,
        'milestones' => [['label' => 'All', 'mode' => 'percent', 'value' => 100, 'trigger' => 'date', 'due_on' => '2026-12-10']],
    ]))->assertSessionHasErrors('current_period');

    expect(Contract::query()->count())->toBe(0);
});

test('a contract needs its cycle chosen: there is no default', function () {
    ['client' => $client, 'owner' => $owner] = historyScenario();

    $this->actingAs($owner)->post('/contracts', existingSubscription($client, ['cycle' => null, 'current_period' => null]))
        ->assertSessionHasErrors('cycle');
});

test('an account manager can bring in an unpaid existing subscription but not record a payment before Khazna', function () {
    ['client' => $client, 'office' => $office] = historyScenario();
    $manager = User::factory()->accountManager()->forOffice($office->id)->create();

    $this->actingAs($manager)->post('/contracts', existingSubscription($client))->assertForbidden();
    expect(Contract::query()->count())->toBe(0);

    $this->actingAs($manager)->post('/contracts', existingSubscription($client, ['current_period' => 'unpaid']))->assertSessionHasNoErrors();
    expect(Due::query()->sole()->status)->toBe(DueStatus::Pending);
});

test('the periods-before-Khazna screen lists contracts whose running period has no due, and records the decisions', function () {
    ['client' => $client, 'owner' => $owner] = historyScenario();

    // Entered on 2 Dec with the last renewal as start date: no due for the running period.
    $paid = Contract::factory()->create(['client_id' => $client->id, 'cycle' => Cycle::Yearly, 'starts_on' => '2026-01-02', 'amount_cents' => 750_000]);
    $owed = Contract::factory()->create(['cycle' => Cycle::Yearly, 'starts_on' => '2026-06-15', 'amount_cents' => 2_350_000]);
    // Its running period already has a due (canceled counts: someone decided).
    $decided = Contract::factory()->create(['cycle' => Cycle::Yearly, 'starts_on' => '2025-12-01']);
    Due::factory()->forClient($decided->client)->create(['contract_id' => $decided->id, 'period' => '2026-12-01', 'due_on' => '2026-12-01', 'status' => DueStatus::Canceled]);
    // Not listed: starts later, paused, or a project.
    Contract::factory()->create(['cycle' => Cycle::Yearly, 'starts_on' => '2027-01-10']);
    Contract::factory()->create(['cycle' => Cycle::Yearly, 'starts_on' => '2026-03-01', 'status' => ContractStatus::Paused]);
    Contract::factory()->create(['type' => ContractType::CustomProject, 'cycle' => Cycle::Once, 'starts_on' => '2026-03-01']);

    $this->actingAs($owner)->get('/contracts/current-periods')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('contracts/CurrentPeriods')
            ->has('rows', 2)
            ->where('rows.0.contractId', $paid->id)
            ->where('rows.0.periodStart', '2026-01-02')
            ->where('rows.0.periodEnd', '2027-01-01')
            ->where('rows.1.contractId', $owed->id)
            ->where('rows.1.periodStart', '2026-06-15'));

    $this->actingAs($owner)
        ->post('/contracts/current-periods', ['rows' => [
            ['contract_id' => $paid->id, 'status' => 'paid_before_khazna', 'paid_on' => null],
            ['contract_id' => $owed->id, 'status' => 'unpaid'],
        ]])
        ->assertRedirect('/contracts/current-periods')
        ->assertSessionHasNoErrors();

    expect($paid->dues()->sole()->status)->toBe(DueStatus::Paid)
        ->and(duePayment($paid->dues()->sole())->paid_on->toDateString())->toBe('2026-01-02')
        ->and($owed->dues()->sole()->status)->toBe(DueStatus::Pending)
        ->and($owed->dues()->sole()->isOverdue())->toBeTrue();

    $this->actingAs($owner)->get('/contracts/current-periods')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 0));

    // Saving the same period twice is refused rather than paying it twice.
    $this->actingAs($owner)
        ->post('/contracts/current-periods', ['rows' => [['contract_id' => $paid->id, 'status' => 'paid_before_khazna']]])
        ->assertSessionHasErrors('rows.0.status');

    expect(Payment::query()->count())->toBe(1);
});

test('the periods-before-Khazna screen is for the owner and finance', function () {
    ['office' => $office] = historyScenario();
    $contract = Contract::factory()->create(['cycle' => Cycle::Yearly, 'starts_on' => '2026-01-02']);
    $manager = User::factory()->accountManager()->forOffice($office->id)->create();

    $this->actingAs($manager)->get('/contracts/current-periods')->assertForbidden();
    $this->actingAs($manager)
        ->post('/contracts/current-periods', ['rows' => [['contract_id' => $contract->id, 'status' => 'unpaid']]])
        ->assertForbidden();

    $this->actingAs(User::factory()->finance()->create())->get('/contracts/current-periods')->assertOk();
    expect(Due::query()->count())->toBe(0);
});
