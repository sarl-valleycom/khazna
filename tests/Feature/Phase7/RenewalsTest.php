<?php

use App\Actions\Dues\GenerateDues;
use App\Actions\Payments\RecordPayment;
use App\Data\PaymentInput;
use App\Enums\ClientEventType;
use App\Enums\ClientLifecycle;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Enums\PaymentMethod;
use App\Enums\RenewalDeclineReason;
use App\Enums\RenewalState;
use App\Enums\Role;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Account;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\DueReminder;
use App\Models\Office;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\Renewals\NextRenewal;
use App\Support\Renewals\RenewalLadder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function renewalDay(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'Africa/Algiers');
}

function renewalContract(array $overrides = []): Contract
{
    return Contract::factory()->create([
        'type' => ContractType::SaasRenewal,
        'cycle' => Cycle::Yearly,
        'starts_on' => '2026-02-01',
        'amount_cents' => 12_000_000,
        'status' => ContractStatus::Active,
        'auto_renew' => true,
        ...$overrides,
    ]);
}

/** A live website billed on a yearly contract that starts on 1 Feb 2026, its first year paid. */
function renewalPaidService(Client $client): Service
{
    $type = ServiceType::query()->where('kind', ServiceKind::Website->value)->where('active', true)->orderBy('position')->firstOrFail();

    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => $type->id,
        'status' => 'active',
        'hostname' => 'atlas-travel.dz',
        'since' => '2026-02-01',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-02-01', 'quantity' => 1, 'unit_amount_cents' => 12_000_000],
    ])->assertSessionHasNoErrors();

    $service = Service::query()->latest('id')->firstOrFail();
    $contract = renewalContractOf($service);
    $due = app(GenerateDues::class)->ensurePeriod($contract, renewalDay('2026-02-01'));
    renewalPay($due);

    return $service;
}

function renewalContractOf(Service $service): Contract
{
    return Contract::query()->findOrFail(ContractItem::query()->where('service_id', $service->id)->current()->sole()->contract_id);
}

function renewalPay(Due $due, ?int $cents = null): void
{
    $account = Account::query()->where('opening_date', '2025-01-01')->first()
        ?? Account::factory()->forOffice(Office::factory()->create())->create(['opening_date' => '2025-01-01']);
    $owner = User::query()->where('role', Role::Owner->value)->first() ?? User::factory()->owner()->create();

    app(RecordPayment::class)->handle($owner, $due, new PaymentInput($cents ?? $due->remainingCents(), $account->id, PaymentMethod::Cash, '2026-12-01', null, null, null, false));
}

/** @return list<string> */
function renewalEventTypes(int $clientId): array
{
    return ClientEvent::query()->where('client_id', $clientId)->orderBy('id')->pluck('type')
        ->map(fn ($type): string => $type instanceof ClientEventType ? $type->value : (string) $type)->all();
}

test('the next renewal is the earliest open due, else the period after the paid one (REN-01)', function () {
    $next = app(NextRenewal::class);
    $today = renewalDay('2026-12-03');

    // Monthly on the 31st: a period paid through 30 Dec renews on 31 Dec.
    $monthly = renewalContract(['cycle' => Cycle::Monthly, 'starts_on' => '2026-01-31']);
    expect($next->resolve($monthly, null, renewalDay('2026-12-30'), $today)?->toDateString())->toBe('2026-12-31')
        // An open due wins, even an overdue one.
        ->and($next->resolve($monthly, renewalDay('2026-10-31'), renewalDay('2026-12-30'), $today)?->toDateString())->toBe('2026-10-31')
        // Never paid: the next date it bills, from today.
        ->and($next->resolve($monthly, null, null, $today)?->toDateString())->toBe('2026-12-31');

    // Quarterly from 15 Jan: paid through 14 Jan 2027 renews on 15 Jan 2027.
    $quarterly = renewalContract(['cycle' => Cycle::Quarterly, 'starts_on' => '2026-01-15']);
    expect($next->resolve($quarterly, null, renewalDay('2027-01-14'), $today)?->toDateString())->toBe('2027-01-15')
        // Paid long ago and nothing open: the next date from today, not a date in the past.
        ->and($next->resolve($quarterly, null, renewalDay('2026-04-14'), $today)?->toDateString())->toBe('2027-01-15');

    // Yearly from 1 Feb: the 2026 year paid means 1 Feb 2027, beyond the 30-day dues window.
    $yearly = renewalContract();
    expect($next->resolve($yearly, null, renewalDay('2027-01-31'), $today)?->toDateString())->toBe('2027-02-01')
        ->and($next->forContract($yearly, $today)?->toDateString())->toBe('2027-02-01');

    // Projects, costs and stopped contracts do not renew.
    foreach ([
        renewalContract(['type' => ContractType::CustomProject, 'cycle' => Cycle::Once]),
        renewalContract(['status' => ContractStatus::Paused]),
        renewalContract(['status' => ContractStatus::Canceled]),
    ] as $contract) {
        expect($next->forContract($contract, $today))->toBeNull();
    }

    // A due already generated is the renewal.
    $due = app(GenerateDues::class)->ensurePeriod($monthly, renewalDay('2026-12-31'));
    expect($next->forContract($monthly, $today)?->toDateString())->toBe($due->due_on->toDateString());
});

test('the notice ladder says when to contact a client (REN-03)', function () {
    $on = renewalDay('2027-02-01');

    expect(RenewalLadder::currentStep(Cycle::Yearly, $on, renewalDay('2026-12-02')))->toBeNull()
        ->and(RenewalLadder::currentStep(Cycle::Yearly, $on, renewalDay('2026-12-03')))->toBe(-60)
        ->and(RenewalLadder::currentStep(Cycle::Yearly, $on, renewalDay('2027-01-02')))->toBe(-30)
        ->and(RenewalLadder::currentStep(Cycle::Yearly, $on, renewalDay('2027-02-20')))->toBe(15)
        ->and(RenewalLadder::currentStep(Cycle::Monthly, renewalDay('2026-12-31'), renewalDay('2026-12-24')))->toBe(-7)
        ->and(RenewalLadder::toContact(Cycle::Yearly, $on, null, renewalDay('2026-12-03')))->toBeTrue()
        ->and(RenewalLadder::toContact(Cycle::Yearly, $on, renewalDay('2026-12-03'), renewalDay('2026-12-20')))->toBeFalse()
        ->and(RenewalLadder::toContact(Cycle::Yearly, $on, renewalDay('2026-12-03'), renewalDay('2027-01-02')))->toBeTrue()
        // A confirmed renewal needs no more notices before its date, only once it is unpaid on the day.
        ->and(RenewalLadder::toContact(Cycle::Yearly, $on, null, renewalDay('2027-01-02'), confirmed: true))->toBeFalse()
        ->and(RenewalLadder::toContact(Cycle::Yearly, $on, null, renewalDay('2027-02-01'), confirmed: true))->toBeTrue();
});

test('scenario 1: a renewal is to contact at step -60, not after a reminder, and again at step -30', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create(['name' => 'Atlas Travel', 'phone' => '0550123456']);
    $contract = renewalContract(['client_id' => $client->id]);

    $this->get('/renewals?contact=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('renewals/Index')
        ->where('toContactCount', 1)
        ->has('rows', 1)
        ->where('rows.0.contractId', $contract->id)
        ->where('rows.0.renewalOn', '2027-02-01')
        ->where('rows.0.step', -60)
        ->where('rows.0.toContact', true)
        ->where('rows.0.amountCents', 12_000_000));

    $response = $this->postJson("/renewals/{$contract->id}/remind", ['renewal_on' => '2027-02-01'])->assertOk();
    expect($response->json('url'))->toStartWith('https://wa.me/213550123456?text=')
        ->and($response->json('message'))->toContain('Atlas Travel')->toContain('01/02/2027');

    // Acting on it created the renewal's due, beyond the 30-day generation window.
    $due = Due::query()->where('contract_id', $contract->id)->sole();
    expect($due->due_on->toDateString())->toBe('2027-02-01')
        ->and($due->renewal_state)->toBe(RenewalState::Notified)
        ->and(DueReminder::query()->where('due_id', $due->id)->count())->toBe(1);

    $this->get('/renewals?contact=1')->assertInertia(fn (AssertableInertia $page) => $page->where('toContactCount', 0)->has('rows', 0));

    CarbonImmutable::setTestNow(renewalDay('2027-01-01')->setTime(9, 0));
    $this->get('/renewals?contact=1')->assertInertia(fn (AssertableInertia $page) => $page->where('toContactCount', 0));

    CarbonImmutable::setTestNow(renewalDay('2027-01-02')->setTime(9, 0));
    $this->get('/renewals?contact=1')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('toContactCount', 1)
        ->where('rows.0.step', -30)
        ->where('rows.0.stateLabel', 'Notified'));
});

test('a stale renewal date is refused, and notified or confirmed count as contact', function () {
    $this->actingAsRole(Role::Owner);
    $contract = renewalContract();

    $this->post("/renewals/{$contract->id}/answer", ['renewal_on' => '2028-02-01', 'state' => 'confirmed'])->assertSessionHasErrors('renewal');
    expect(Due::query()->count())->toBe(0);

    $this->post("/renewals/{$contract->id}/answer", ['renewal_on' => '2027-02-01', 'state' => 'confirmed', 'note' => 'Will pay in January'])->assertSessionHasNoErrors();

    $due = Due::query()->where('contract_id', $contract->id)->sole();
    expect($due->renewal_state)->toBe(RenewalState::Confirmed)
        ->and(ClientEvent::query()->where('type', ClientEventType::RenewalConfirmed->value)->sole()->summary)->toContain('Will pay in January');

    // Confirmed: no notice before the date.
    CarbonImmutable::setTestNow(renewalDay('2027-01-02')->setTime(9, 0));
    $this->get('/renewals?contact=1')->assertInertia(fn (AssertableInertia $page) => $page->where('toContactCount', 0));
});

test('a confirmed renewal cannot be set back to notified', function () {
    $this->actingAsRole(Role::Owner);
    $contract = renewalContract();

    $this->post("/renewals/{$contract->id}/answer", ['renewal_on' => '2027-02-01', 'state' => 'confirmed'])->assertSessionHasNoErrors();
    $this->post("/renewals/{$contract->id}/answer", ['renewal_on' => '2027-02-01', 'state' => 'notified'])
        ->assertSessionHasErrors(['renewal' => 'The client already confirmed this renewal.']);

    $due = Due::query()->where('contract_id', $contract->id)->sole();
    expect($due->renewal_state)->toBe(RenewalState::Confirmed)
        ->and(ClientEvent::query()->where('type', ClientEventType::RenewalNotified->value)->count())->toBe(0);

    // Confirming again is still recorded as contact, and notified still moves forward to confirmed.
    $this->post("/renewals/{$contract->id}/answer", ['renewal_on' => '2027-02-01', 'state' => 'confirmed'])->assertSessionHasNoErrors();
    expect(ClientEvent::query()->where('type', ClientEventType::RenewalConfirmed->value)->count())->toBe(2);

    $other = renewalContract();
    $this->post("/renewals/{$other->id}/answer", ['renewal_on' => '2027-02-01', 'state' => 'notified'])->assertSessionHasNoErrors();
    $this->post("/renewals/{$other->id}/answer", ['renewal_on' => '2027-02-01', 'state' => 'confirmed'])->assertSessionHasNoErrors();
    expect(Due::query()->where('contract_id', $other->id)->sole()->renewal_state)->toBe(RenewalState::Confirmed);
});

test('a late renewal says how late it is, apart from the notice step it reached', function () {
    $this->actingAsRole(Role::Owner);
    // Monthly, its 10 Nov renewal still unpaid on 3 Dec: the ladder is at its "5 days after" notice.
    $contract = renewalContract(['cycle' => Cycle::Monthly, 'starts_on' => '2026-10-10']);
    app(GenerateDues::class)->ensurePeriod($contract, renewalDay('2026-11-10'));
    $ahead = renewalContract();

    $this->get('/renewals?tab=overdue')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('rows', 1)
        ->where('rows.0.contractId', $contract->id)
        ->where('rows.0.renewalOn', '2026-11-10')
        ->where('rows.0.timingLabel', '23 days late')
        ->where('rows.0.step', 5)
        ->where('rows.0.stepLabel', 'Notice 5 days after the date'));

    $this->get('/renewals?tab=later')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('rows.0.contractId', $ahead->id)
        ->where('rows.0.timingLabel', 'in 60 days')
        ->where('rows.0.stepLabel', 'Notice 60 days before the date'));
});

test('scenario 2: a declined renewal cancels its due, schedules the services to end on the paid-through date, and the nightly job ends them', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $service = renewalPaidService($client);
    $contract = renewalContractOf($service);

    $this->get('/renewals')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('rows.0.contractId', $contract->id)
        ->where('rows.0.paidThrough', '2027-01-31')
        ->where('rows.0.services.0.id', $service->id));

    $this->post("/renewals/{$contract->id}/decline", ['renewal_on' => '2027-02-01', 'reason' => 'competitor', 'note' => 'Moved to another agency'])
        ->assertSessionHasNoErrors();

    $due = Due::query()->where('contract_id', $contract->id)->whereDate('due_on', '2027-02-01')->sole();
    $service->refresh();

    expect($due->status)->toBe(DueStatus::Canceled)
        ->and($due->canceled_reason)->toContain('going to a competitor')->toContain('Moved to another agency')
        ->and($due->renewal_state)->toBe(RenewalState::Declined)
        ->and($due->renewal_decline_reason)->toBe(RenewalDeclineReason::Competitor)
        ->and($contract->refresh()->status)->toBe(ContractStatus::Canceled)
        ->and($service->status)->toBe(ServiceStatus::Active)
        ->and($service->scheduled_end_on->toDateString())->toBe('2027-01-31')
        ->and($service->scheduled_end_reason)->toBe(ServiceEndReason::MovedToCompetitor)
        ->and($client->refresh()->lifecycle)->toBe(ClientLifecycle::Active);

    $this->get('/renewals?tab=declined')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('declined', 1)
        ->where('declined.0.reasonLabel', 'Going to a competitor'));

    // The day before, nothing ends; on the paid-through date, the service ends with the reason.
    CarbonImmutable::setTestNow(renewalDay('2027-01-30')->setTime(1, 45));
    $this->artisan('services:apply-scheduled-ends')->assertSuccessful();
    expect($service->refresh()->status)->toBe(ServiceStatus::Active);

    CarbonImmutable::setTestNow(renewalDay('2027-01-31')->setTime(1, 45));
    $this->artisan('services:apply-scheduled-ends')->assertSuccessful();
    $service->refresh();

    expect($service->status)->toBe(ServiceStatus::Ended)
        ->and($service->ended_on->toDateString())->toBe('2027-01-31')
        ->and($service->end_reason)->toBe(ServiceEndReason::MovedToCompetitor)
        ->and($service->scheduled_end_on)->toBeNull()
        ->and($client->refresh()->lifecycle)->toBe(ClientLifecycle::Former);

    $types = renewalEventTypes($client->id);
    $declined = array_search('renewal.declined', $types, true);
    $ended = array_search('service.ended', $types, true);
    $former = array_search('client.lifecycle_changed', array_slice($types, (int) $ended, preserve_keys: true), true);

    expect($declined)->not->toBeFalse()
        ->and($ended)->toBeGreaterThan($declined)
        ->and($former)->toBeGreaterThan($ended);

    // Running again changes nothing.
    $this->artisan('services:apply-scheduled-ends')->assertSuccessful();
    expect(ClientEvent::query()->where('type', ClientEventType::ServiceEnded->value)->count())->toBe(1);
});

test('declining needs the right to stop the contract, and a due with payments cannot be declined', function () {
    $client = Client::factory()->create();
    $this->actingAsRole(Role::Owner);
    $service = renewalPaidService($client);
    $contract = renewalContractOf($service);

    $this->actingAsRole(Role::Technical);
    $this->post("/renewals/{$contract->id}/decline", ['renewal_on' => '2027-02-01', 'reason' => 'price'])->assertForbidden();
    $this->get('/renewals')->assertForbidden();

    $this->actingAsRole(Role::Owner);
    $due = app(GenerateDues::class)->ensurePeriod($contract, renewalDay('2027-02-01'));
    $this->get('/renewals')->assertInertia(fn (AssertableInertia $page) => $page->where('rows.0.canDecline', true));

    renewalPay($due, 1_000_000);

    // The page stops offering what the server refuses.
    $this->get('/renewals')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('rows.0.contractId', $contract->id)
        ->where('rows.0.canDecline', false));
    $this->post("/renewals/{$contract->id}/decline", ['renewal_on' => '2027-02-01', 'reason' => 'price'])->assertSessionHasErrors('reason');
    expect($contract->refresh()->status)->toBe(ContractStatus::Active)
        ->and($service->refresh()->scheduled_end_on)->toBeNull();
});

test('paying a renewal due writes renewal.paid on each service with the new paid-through date', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $service = renewalPaidService($client);
    $contract = renewalContractOf($service);

    $due = app(GenerateDues::class)->ensurePeriod($contract, renewalDay('2027-02-01'));
    renewalPay($due, 2_000_000);
    expect(ClientEvent::query()->where('type', ClientEventType::RenewalPaid->value)->where('subject_id', $due->id)->count())->toBe(0);

    renewalPay($due->refresh());

    $event = ClientEvent::query()->where('type', ClientEventType::RenewalPaid->value)->where('subject_id', $due->id)->sole();
    expect($event->service_id)->toBe($service->id)
        ->and($event->payload['paid_through'])->toBe('2028-01-31')
        ->and($event->summary)->toContain('paid through');
});
