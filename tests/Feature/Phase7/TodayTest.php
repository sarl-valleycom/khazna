<?php

use App\Actions\Dues\GenerateDues;
use App\Actions\Payments\RecordPayment;
use App\Data\PaymentInput;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Enums\MonitorStatus;
use App\Enums\PaymentMethod;
use App\Enums\RenewalState;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Account;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Monitor;
use App\Models\Office;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Models\ServiceType;
use App\Models\User;
use App\Queries\SuspensionQuery;
use App\Support\Renewals\RenewalLadder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Algiers'));
    Http::preventStrayRequests();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function todayService(Client $client, ServiceKind $kind, array $overrides = []): Service
{
    $type = ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();

    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => $type->id,
        'status' => 'active',
        'hostname' => 'atlas-travel.dz',
        ...$overrides,
    ])->assertSessionHasNoErrors();

    return Service::query()->latest('id')->firstOrFail();
}

function todayDueOf(Service $service, string $period): Due
{
    $contract = Contract::query()->findOrFail(ContractItem::query()->where('service_id', $service->id)->current()->sole()->contract_id);

    return app(GenerateDues::class)->ensurePeriod($contract, CarbonImmutable::parse($period, 'Africa/Algiers'));
}

function todayAccount(): Account
{
    return Account::query()->first() ?? Account::factory()->forOffice(Office::factory()->create())->create(['opening_date' => '2025-01-01']);
}

/** A world with something in every section: an urgent deadline, a monitor down, an overdue renewal due, a mismatch. */
function todayWorld(): array
{
    $client = Client::factory()->create(['name' => 'Atlas Travel']);

    $hosting = todayService($client, ServiceKind::Hosting, [
        'deadlines' => ['hosting_expiry' => '2026-12-08'],
        'since' => '2026-11-25',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-11-25', 'quantity' => 1, 'unit_amount_cents' => 4_000_000],
    ]);
    $due = todayDueOf($hosting, '2026-11-25');
    Monitor::query()->where('service_id', $hosting->id)->update(['status' => MonitorStatus::Down->value, 'last_changed_at' => now()]);

    $domain = todayService($client, ServiceKind::Domain, [
        'hostname' => 'atlas-travel.com',
        'deadlines' => ['registry_expiry' => '2027-01-10'],
        'since' => '2026-06-02',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-06-02', 'quantity' => 1, 'unit_amount_cents' => 300_000],
    ]);
    $paid = todayDueOf($domain, '2026-06-02');
    app(RecordPayment::class)->handle(User::query()->where('role', Role::Owner->value)->firstOrFail(), $paid, new PaymentInput(300_000, todayAccount()->id, PaymentMethod::Cash, '2026-06-05', null, null, null, false));

    return ['client' => $client, 'hosting' => $hosting, 'domain' => $domain, 'due' => $due];
}

test('Today shows each section only to someone with its capability, ten rows at most (TOD-01, TOD-02)', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $world = todayWorld();

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('today/Index')
        ->where('userName', $owner->name)
        ->where('sections.deadlines.count', 1)
        ->where('sections.deadlines.rows.0.serviceId', $world['hosting']->id)
        ->where('sections.monitors.count', 1)
        ->where('sections.monitors.rows.0.serviceId', $world['hosting']->id)
        ->where('sections.overdue.count', 1)
        ->where('sections.overdue.rows.0.remainingCents', 4_000_000)
        ->where('sections.overdue.rows.0.daysLate', 8)
        ->where('sections.renewals.count', 1)
        ->where('sections.renewals.rows.0.contractId', $world['due']->contract_id)
        ->has('sections.followUps')
        ->has('sections.suspensions')
        ->has('declineReasons', 6));

    // A technician: the service sections, none about money.
    $this->actingAsRole(Role::Technical);
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('sections.followUps')
        ->has('sections.deadlines')
        ->has('sections.monitors')
        ->has('sections.mismatches')
        ->missing('sections.renewals')
        ->missing('sections.overdue')
        ->missing('sections.suspensions')
        ->where('declineReasons', [])
        ->where('counts.renewals', null)
        ->where('counts.deadlines', 1)
        ->where('counts.monitors', 1));
    expect($this->get('/')->getContent())->not->toContain('4000000');

    // The triage page moved to /dues with its tabs.
    $this->actingAs($owner);
    $this->get('/dues?tab=overdue')->assertInertia(fn (AssertableInertia $page) => $page->component('triage/Index'));

    // Ten rows, the count says how many in all.
    foreach (range(1, 11) as $i) {
        ServiceDeadline::query()->create([
            'service_id' => $world['hosting']->id, 'kind' => 'custom', 'label' => "Check {$i}",
            'due_on' => '2026-12-05', 'status' => 'open', 'recurs' => 'none', 'source' => 'manual',
        ]);
    }
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sections.deadlines.count', 12)
        ->has('sections.deadlines.rows', 10));
});

test('scenario 4 on Today: a provider expiry before the paid-through date is listed with its message', function () {
    $this->actingAsRole(Role::Owner);
    $world = todayWorld();

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sections.mismatches.count', 1)
        ->where('sections.mismatches.rows.0.serviceId', $world['domain']->id)
        ->where('sections.mismatches.rows.0.message', 'Client paid through 1 Jun 2027, but the domain expires at the registrar on 10 Jan 2027.'));
});

test('the sidebar counts renewals, deadlines and monitors, and a change of mine recounts them (TOD-03)', function () {
    $this->actingAsRole(Role::Owner);
    $world = todayWorld();

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('counts.renewals', 1)
        ->where('counts.deadlines', 1)
        ->where('counts.monitors', 1));

    $deadline = ServiceDeadline::query()->where('service_id', $world['hosting']->id)->sole();
    $this->post("/deadlines/{$deadline->id}/handle", ['next_on' => '2027-12-08'])->assertSessionHasNoErrors();

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('counts.deadlines', 0));
});

test('scenario 9: a due 30 days overdue lists its service for suspension; suspended then paid, the owner is told to resume it', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create(['name' => 'Atlas Travel']);
    $site = todayService($client, ServiceKind::Website, [
        'since' => '2026-11-03',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-11-03', 'quantity' => 1, 'unit_amount_cents' => 6_000_000],
    ]);
    $due = todayDueOf($site, '2026-11-03');

    // 29 days late: not yet.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Algiers'));
    $this->get('/services/non-payment')->assertInertia(fn (AssertableInertia $page) => $page->component('services/Suspensions')->has('rows', 0));

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Algiers'));
    $this->get('/services/non-payment')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('thresholdDays', 30)
        ->has('rows', 1)
        ->where('rows.0.serviceId', $site->id)
        ->where('rows.0.dueId', $due->id)
        ->where('rows.0.days', 30)
        ->where('rows.0.canSuspend', true));
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.suspensions.count', 1));

    // The morning run proposes it to the owner, never suspends it.
    $this->artisan('notifications:digest', ['--no-mail' => true])->assertSuccessful();
    $proposal = $owner->notifications()->where('type', 'suspension')->sole();
    expect($proposal->data['action'])->toBe('Suspend')
        ->and($proposal->data['url'])->toContain('suspend=non_payment')
        ->and($site->refresh()->status)->toBe(ServiceStatus::Active);

    // The suspend form opens with the non-payment message.
    $this->get("/services/{$site->id}?suspend=non_payment")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('suspendReason', fn (?string $reason): bool => $reason !== null && str_contains($reason, '03/11/2026') && str_contains($reason, '30 days')));

    $this->post("/services/{$site->id}/status", ['transition' => 'suspend', 'reason' => 'Not paid since 3 Nov 2026'])->assertSessionHasNoErrors();
    expect($site->refresh()->status)->toBe(ServiceStatus::Suspended);
    $this->get('/services/non-payment')->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 0));

    // Paid: the owner gets "Resume service".
    $this->post("/dues/{$due->id}/payments", ['amount_cents' => 6_000_000, 'account_id' => todayAccount()->id, 'method' => 'ccp', 'paid_on' => '2026-12-03'])->assertSessionHasNoErrors();
    $resume = $owner->notifications()->where('type', 'service_resume')->sole();
    expect($resume->data['action'])->toBe('Resume service')
        ->and($resume->data['url'])->toContain("/services/{$site->id}");

    // Someone who may see billing but not manage services sees the list without the button.
    $this->actingAsRole(Role::Finance);
    $this->get('/services/non-payment')->assertOk();
    $this->actingAsRole(Role::Technical);
    $this->get('/services/non-payment')->assertForbidden();
});

test('the owner sets the notice ladder, the messages, the Play date, the suspension delay and the quiet days', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $android = todayService($client, ServiceKind::AndroidApp, ['hostname' => null, 'identifier' => 'dz.atlas.app']);
    expect(ServiceDeadline::query()->where('service_id', $android->id)->sole()->due_on->toDateString())->toBe('2027-08-31');

    $this->get('/settings')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.renewalLadder.yearly', '-60, -30, -7, 0, 7, 15')
        ->where('page.renewalLadder.monthly', '-7, 0, 5')
        ->where('page.renewalTemplates.before.fr', RenewalLadder::DEFAULT_TEMPLATES['before']['fr'])
        ->where('page.storeTargetApiMonth', 8)
        ->where('page.storeTargetApiDay', 31)
        ->where('page.suspensionAfterDays', 30)
        ->where('page.monitorQuietDays', 7));

    $base = ['week_start' => 'saturday', 'reminder_template' => 'Hello {client}', 'currency_label' => 'DA', 'salary_due_day' => 5];

    $this->patch('/settings', [...$base, 'renewal_ladder' => ['yearly' => 'soon']])->assertSessionHasErrors('renewal_ladder.yearly');
    $this->patch('/settings', [...$base, 'renewal_ladder' => ['yearly' => '-400, 0']])->assertSessionHasErrors('renewal_ladder.yearly');
    $this->patch('/settings', [...$base, 'store_target_api_month' => 2, 'store_target_api_day' => 31])->assertSessionHasErrors('store_target_api_day');

    $templates = RenewalLadder::DEFAULT_TEMPLATES;
    $templates['before']['fr'] = 'Salut {client}, {services} le {renewal_date}.';

    $this->patch('/settings', [
        ...$base,
        'renewal_ladder' => ['yearly' => '0, -45, -15, 10', 'quarterly' => '-21, -7, 0, 7', 'monthly' => '-7, 0, 5'],
        'renewal_templates' => $templates,
        'store_target_api_month' => 9,
        'store_target_api_day' => 15,
        'suspension_after_days' => 45,
        'monitor_quiet_days' => 3,
    ])->assertRedirect('/settings')->assertSessionHasNoErrors();

    expect(RenewalLadder::steps(Cycle::Yearly))->toBe([-45, -15, 0, 10])
        ->and(RenewalLadder::template('before', null))->toBe('Salut {client}, {services} le {renewal_date}.')
        ->and(SuspensionQuery::thresholdDays())->toBe(45)
        // DL-03: the open target API deadline moved with the setting.
        ->and(ServiceDeadline::query()->where('service_id', $android->id)->sole()->due_on->toDateString())->toBe('2027-09-15');

    $this->actingAsRole(Role::Finance);
    $this->patch('/settings', [...$base, 'suspension_after_days' => 5])->assertForbidden();
    expect(SuspensionQuery::thresholdDays())->toBe(45);
});

test('the dashboard counts this month\'s renewals by outcome, with the renewal rate (REN-06)', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $renewal = fn (): Contract => Contract::factory()->create([
        'client_id' => $client->id, 'type' => ContractType::SaasRenewal, 'cycle' => Cycle::Yearly,
        'starts_on' => '2025-12-01', 'amount_cents' => 100_000, 'status' => ContractStatus::Active,
    ]);
    $due = fn (Contract $contract, string $on, DueStatus $status, ?RenewalState $state = null): Due => Due::factory()->forClient($client)->create([
        'contract_id' => $contract->id, 'due_on' => $on, 'period' => $on, 'amount_due_cents' => 100_000,
        'amount_paid_cents' => $status === DueStatus::Paid ? 100_000 : 0, 'status' => $status, 'renewal_state' => $state,
    ]);

    $due($renewal(), '2026-12-01', DueStatus::Paid);
    $due($renewal(), '2026-12-02', DueStatus::Canceled, RenewalState::Declined);
    $due($renewal(), '2026-12-02', DueStatus::Pending);
    $due($renewal(), '2026-12-20', DueStatus::Pending);
    // Not renewals this month: canceled with the contract, last month, a one-off project.
    $due($renewal(), '2026-12-05', DueStatus::Canceled);
    $due($renewal(), '2026-11-28', DueStatus::Paid);
    $due(Contract::factory()->create(['client_id' => $client->id, 'type' => ContractType::CustomProject, 'cycle' => Cycle::Once]), '2026-12-01', DueStatus::Paid);

    $this->get('/dashboard')->assertInertia(fn (AssertableInertia $page) => $page
        ->loadDeferredProps(fn (AssertableInertia $reloaded) => $reloaded
            ->where('kpis.renewalsMonth', ['paid' => 1, 'declined' => 1, 'open' => 2, 'rate' => 33])));
});
