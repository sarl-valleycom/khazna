<?php

use App\Actions\Ledger\RecordTransfer;
use App\Actions\Ledger\SaveReconciliation;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Client;
use App\Models\Due;
use App\Models\Office;
use App\Models\Payment;
use App\Models\Transfer;
use App\Models\User;
use App\Queries\CashReportQuery;
use App\Queries\ForecastQuery;
use App\Support\Metrics\DashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-03-11 10:00:00');

    $this->ghardaia = Office::factory()->create(['name' => 'Ghardaia']);
    $this->alger = Office::factory()->create(['name' => 'Alger']);

    $make = fn (Office $office, string $name, int $balance): Account => Account::factory()->forOffice($office)->create([
        'name' => $name, 'opening_balance_cents' => $balance, 'opening_date' => '2026-01-01',
    ]);
    $this->own = $make($this->ghardaia, 'Own cash', 33_444_400);
    $this->neighbour = $make($this->ghardaia, 'Neighbour cash', 77_111_100);
    $this->faraway = $make($this->alger, 'Faraway cash', 88_222_200);

    $this->owner = User::factory()->owner()->create();
    $this->user = User::factory()->finance()->forOwnAccount($this->own)->create();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

/** @return array<string, mixed> */
function ownTransfer(Account $from, Account $to, array $overrides = []): array
{
    return [
        'from_account_id' => $from->id,
        'to_account_id' => $to->id,
        'amount_cents' => 1_000_000,
        'fee_cents' => 0,
        'transfer_date' => '2026-03-10',
        'note' => null,
        ...$overrides,
    ];
}

test('the accounts page lists only their own account and totals only its money', function () {
    $this->actingAs($this->user)->get(route('accounts.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('groups', 1)
            ->has('groups.0.accounts', 1)
            ->where('groups.0.accounts.0.id', $this->own->id)
            ->where('groups.0.totalCents', 33_444_400)
            ->where('grandTotalCents', 33_444_400)
            ->where('historyAccounts', []));
});

test('another account cannot be opened, in their office or not', function () {
    $this->actingAs($this->user);

    $this->get(route('accounts.show', $this->own))->assertOk();

    foreach ([$this->neighbour, $this->faraway] as $account) {
        $this->get(route('accounts.show', $account))->assertForbidden();
        $this->get("/accounts/{$account->id}/statement")->assertForbidden();
        $this->get("/accounts/{$account->id}/statement/export")->assertForbidden();
    }
});

test('reconciling never offers or reveals another account', function () {
    $this->actingAs($this->user)->get(route('reconciliations.index', ['account' => $this->neighbour->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('accounts', 1)
            ->where('selectedId', $this->own->id)
            ->where('systemBalanceCents', 33_444_400));
});

test('the dashboard, forecast and cash report count only their own account', function () {
    $balances = (new DashboardMetrics($this->user, $this->user->office_id))->accountBalances();
    expect($balances)->toHaveCount(1)
        ->and($balances[0]['totalCents'])->toBe(33_444_400)
        ->and($balances[0]['accounts'])->toHaveCount(1);

    $forecast = app(ForecastQuery::class)->handle($this->user, 30, false);
    expect($forecast['cashAccount'])->toBe('Own cash')
        ->and(json_encode($forecast))->not->toContain('Neighbour cash')
        ->and(json_encode($forecast))->not->toContain((string) (33_444_400 + 77_111_100));
});

test('the cash report leaves out transfers between accounts they do not see', function () {
    app(RecordTransfer::class)->handle($this->owner, $this->neighbour->id, $this->faraway->id, 5_550_000, 0, '2026-03-09', null);
    app(RecordTransfer::class)->handle($this->user, $this->own->id, $this->faraway->id, 1_000_000, 0, '2026-03-10', null);

    $this->actingAs($this->user)->get(route('reports.cash'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('accounts', 1)
            ->where('accounts.0.id', $this->own->id));

    $report = app(CashReportQuery::class)->handle($this->user, CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-11'), $this->user->office_id, null);
    $office = collect($report['offices'])->firstWhere('officeId', $this->ghardaia->id);

    expect($report['offices'])->toHaveCount(1)
        ->and($office['sentCents'])->toBe(1_000_000)
        ->and($office['receivedCents'])->toBe(0)
        ->and($office['balanceCents'])->toBe(32_444_400);
});

test('they can send money from their own account to any account, seeing only its name', function () {
    $this->actingAs($this->user)->get(route('transfers.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('accounts', 1)
            ->where('accounts.0.id', $this->own->id)
            ->has('destinations', 3)
            ->missing('destinations.0.balanceCents')
            ->missing('destinations.0.balanceFormatted'));

    foreach ([$this->neighbour, $this->faraway] as $account) {
        $this->post(route('transfers.store'), ownTransfer($this->own, $account))->assertSessionHasNoErrors()->assertStatus(303);
    }

    expect(Transfer::query()->count())->toBe(2)
        ->and($this->own->balanceCents())->toBe(31_444_400)
        ->and($this->neighbour->balanceCents())->toBe(78_111_100)
        ->and($this->faraway->balanceCents())->toBe(89_222_200);

    $response = $this->get(route('transfers.index'))->assertInertia(fn (Assert $page) => $page->has('transfers', 2));
    expect($response->getContent())->not->toContain('78111100')->not->toContain('89222200');
});

test('they cannot take money out of another account, not even into their own', function () {
    $this->actingAs($this->user);

    $this->post(route('transfers.store'), ownTransfer($this->neighbour, $this->own))->assertSessionHasErrors('from_account_id');
    $this->post(route('transfers.store'), ownTransfer($this->neighbour, $this->faraway))->assertSessionHasErrors('from_account_id');

    expect(Transfer::query()->count())->toBe(0);
});

test('a destination must still be a live account with real money', function () {
    $closed = Account::factory()->forOffice($this->ghardaia)->inactive()->create();

    $this->actingAs($this->user)
        ->post(route('transfers.store'), ownTransfer($this->own, $closed))->assertSessionHasErrors('to_account_id');
});

test('they see transfers that touch their account, without the fee another account paid, and reverse none of them', function () {
    $record = app(RecordTransfer::class);
    $record->handle($this->owner, $this->neighbour->id, $this->faraway->id, 7_770_000, 0, '2026-03-08', null);
    $in = $record->handle($this->owner, $this->neighbour->id, $this->own->id, 2_000_000, 12_300, '2026-03-09', null);
    $out = $record->handle($this->user, $this->own->id, $this->faraway->id, 1_000_000, 4_500, '2026-03-10', null);

    $this->actingAs($this->user)->get(route('transfers.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('transfers', 2)
            ->where('transfers.0.id', $out->id)->where('transfers.0.feeCents', 4_500)->where('transfers.0.canReverse', false)
            ->where('transfers.1.id', $in->id)->where('transfers.1.feeCents', 0)->where('transfers.1.canReverse', false));

    $this->post(route('transfers.reverse', $out), ['reason' => 'Oops'])->assertForbidden();
    expect($this->owner->can('reverse', $out))->toBeTrue();
});

test('manual entries are refused on another account', function () {
    $this->actingAs($this->user)->get(route('entries.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('accounts', 1)->where('accounts.0.id', $this->own->id));
});

test('client payments are recorded into and listed for their own account only, and before-Khazna ones into History', function () {
    $client = Client::factory()->create();
    $due = fn (): Due => Due::factory()->forClient($client)->create(['amount_due_cents' => 300_000]);
    $pay = fn (Due $due, Account $into): TestResponse => $this->post("/dues/{$due->id}/payments", [
        'amount_cents' => 300_000, 'account_id' => $into->id, 'method' => PaymentMethod::Cash->value, 'paid_on' => '2026-03-10',
    ]);

    $this->actingAs($this->owner);
    $pay($due(), $this->neighbour)->assertSessionHasNoErrors();
    $elsewhere = Payment::query()->sole();

    $this->actingAs($this->user);
    $pay($due(), $this->neighbour)->assertSessionHasErrors('account_id');
    $pay($due(), $this->own)->assertSessionHasNoErrors();

    $this->post("/dues/{$due()->id}/settle-before-khazna", ['amount_cents' => 300_000, 'paid_on' => '2026-01-01'])->assertSessionHasNoErrors();
    $history = Payment::query()->where('method', PaymentMethod::Historical)->sole();

    expect($history->account->isHistorical())->toBeTrue()
        ->and($history->account->office_id)->toBe($this->ghardaia->id)
        ->and($this->user->can('view', $elsewhere))->toBeFalse()
        ->and($this->user->can('reverse', $elsewhere))->toBeFalse()
        ->and(Payment::query()->visibleTo($this->user)->orderBy('id')->pluck('account_id')->all())->toBe([$this->own->id, $history->account_id]);

    // What they recorded as paid before Khazna they can see and correct, but History itself stays closed.
    $this->get(route('clients.show', $client))->assertOk();
    $this->get(route('accounts.show', $history->account_id))->assertForbidden();
    $this->post(route('payments.reverse', $history), ['reason' => 'Wrong amount'])->assertSessionHasNoErrors()->assertStatus(303);
    expect($history->refresh()->isReversed())->toBeTrue();
});

test('the History of another office stays hidden', function () {
    $due = Due::factory()->forClient(Client::factory()->create())->create(['amount_due_cents' => 300_000]);
    $alger = User::factory()->finance()->forOffice($this->alger->id)->create();
    $this->actingAs($alger)->post("/dues/{$due->id}/settle-before-khazna", ['amount_cents' => 300_000, 'paid_on' => '2026-01-01'])->assertSessionHasNoErrors();

    $payment = Payment::query()->sole();
    expect($this->user->can('view', $payment))->toBeFalse()
        ->and(Payment::query()->visibleTo($this->user)->count())->toBe(0);
});

test('the reconcile page opens with several past reconciliations, for the owner too', function () {
    foreach (['2026-03-08', '2026-03-09', '2026-03-10'] as $day) {
        app(SaveReconciliation::class)->handle($this->owner, $this->own->id, $day, 33_444_400, null, false, null);
    }

    foreach ([$this->owner, $this->user] as $viewer) {
        $this->actingAs($viewer)->get(route('reconciliations.index', ['account' => $this->own->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('history', 3)->where('history.0.canAdjust', true));
    }
});

test('finance without an own account keeps seeing the whole office, and only it', function () {
    $finance = User::factory()->finance()->forOffice($this->ghardaia->id)->create();

    $this->actingAs($finance)->get(route('accounts.index'))
        ->assertInertia(fn (Assert $page) => $page->has('groups.0.accounts', 2));
    $this->get(route('transfers.index'))
        ->assertInertia(fn (Assert $page) => $page->has('accounts', 2)->has('destinations', 2));
    $this->post(route('transfers.store'), ownTransfer($this->own, $this->faraway))->assertSessionHasErrors('to_account_id');
});

test('the owner sets the account on the user form, and it never lifts by omission', function () {
    $user = User::factory()->finance()->forOffice($this->ghardaia->id)->create();
    $payload = [
        'name' => $user->name, 'email' => $user->email, 'role' => Role::Finance->value,
        'office_id' => $this->ghardaia->id, 'active' => true,
    ];
    $this->actingAs($this->owner);

    $this->get(route('users.index'))->assertInertia(fn (Assert $page) => $page->has('accounts', 3));

    $this->patch(route('users.update', $user), [...$payload, 'own_account_id' => $this->faraway->id])->assertSessionHasErrors('own_account_id');
    $this->patch(route('users.update', $user), [...$payload, 'own_account_id' => $this->own->id])->assertSessionHasNoErrors();
    expect($user->refresh()->own_account_id)->toBe($this->own->id);

    $this->patch(route('users.update', $user), $payload)->assertSessionHasNoErrors();
    expect($user->refresh()->own_account_id)->toBe($this->own->id);

    // Moving office without saying what happens to the account would leave them seeing nothing.
    $this->patch(route('users.update', $user), [...$payload, 'office_id' => $this->alger->id])->assertSessionHasErrors('own_account_id');

    $this->own->update(['active' => false]);
    $this->get(route('users.index'))->assertInertia(fn (Assert $page) => $page
        ->has('accounts', 3)
        ->where('accounts', fn ($accounts) => collect($accounts)->firstWhere('id', $this->own->id)['name'] === 'Own cash (inactive)'));

    $this->patch(route('users.update', $user), [...$payload, 'own_account_id' => null])->assertSessionHasNoErrors();
    expect($user->refresh()->own_account_id)->toBeNull();
});

test('they cannot lift their own restriction', function () {
    $this->actingAs($this->user)->patch(route('users.update', $this->user), [
        'name' => 'X', 'email' => $this->user->email, 'role' => Role::Finance->value, 'active' => true, 'own_account_id' => null,
    ])->assertForbidden();

    expect($this->user->refresh()->own_account_id)->toBe($this->own->id);
});
