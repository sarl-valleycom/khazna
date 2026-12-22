<?php

use App\Actions\Dues\GenerateDues;
use App\Actions\Payments\RecordPayment;
use App\Data\PaymentInput;
use App\Enums\ClientEventType;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\Direction;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Models\Account;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Office;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Supplier;
use App\Models\User;
use App\Support\PaidThrough;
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

function billingType(ServiceKind $kind): ServiceType
{
    return ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();
}

/** An email service of 25 mailboxes on a yearly contract started a year ago, so a due exists. */
function mailboxPlan(Client $client): array
{
    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => billingType(ServiceKind::Email)->id,
        'status' => 'active',
        'hostname' => 'example.dz',
        'details' => ['mailbox_count' => 25],
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2025-12-10', 'quantity' => 25, 'unit_amount_cents' => 120_000],
    ])->assertSessionHasNoErrors();

    return [Service::query()->latest('id')->firstOrFail(), Contract::query()->latest('id')->firstOrFail()];
}

/** Every line-based contract bills exactly the sum of its current lines (BIL-01). */
function assertAmountsFollowLines(): void
{
    $today = CarbonImmutable::now('Africa/Algiers');

    Contract::query()->whereHas('items')->get()->each(function (Contract $contract) use ($today): void {
        $sum = (int) ContractItem::query()->where('contract_id', $contract->id)->current($today)->sum('amount_cents');
        expect($contract->amount_cents)->toBe($sum, "contract {$contract->id}");
    });
}

test('scenario 2: more mailboxes raise the line and the contract; dues already generated keep their amount and can be adjusted', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    [$service, $contract] = mailboxPlan($client);
    app(GenerateDues::class)->forContract($contract);
    $open = Due::query()->where('contract_id', $contract->id)->where('due_on', '2026-12-10')->sole();
    expect($open->amount_due_cents)->toBe(3_000_000);

    $this->patch("/services/{$service->id}", ['details' => ['mailbox_count' => 30]])->assertSessionHasNoErrors();

    $item = ContractItem::query()->where('service_id', $service->id)->current()->sole();
    expect($item->quantity)->toBe(30)
        ->and($contract->refresh()->amount_cents)->toBe(3_600_000)
        ->and($open->refresh()->amount_due_cents)->toBe(3_000_000);

    // The next due generated uses the new amount.
    app(GenerateDues::class)->forContract($contract, CarbonImmutable::parse('2027-12-01'));
    expect(Due::query()->where('contract_id', $contract->id)->where('due_on', '2027-12-10')->sole()->amount_due_cents)->toBe(3_600_000);

    // The contract page offers to adjust the old one.
    $this->get("/contracts/{$contract->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('lines', 1)
        ->where('lines.0.quantity', 30)
        ->where('dues', fn ($dues) => collect($dues)->contains(fn ($due) => $due['id'] === $open->id && $due['abilities']['adjust'] === true)));

    $this->patch("/dues/{$open->id}/amount", ['amount_cents' => 3_600_000, 'reason' => 'Five more mailboxes from December'])->assertSessionHasNoErrors();
    expect($open->refresh()->amount_due_cents)->toBe(3_600_000)
        ->and(ClientEvent::query()->where('type', ClientEventType::DueAdjusted->value)->sole()->payload)->toMatchArray(['from_cents' => 3_000_000, 'to_cents' => 3_600_000]);

    assertAmountsFollowLines();
});

test('the quantity follows the service the other way too: a line change updates the mailbox count (BIL-08)', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    [$service, $contract] = mailboxPlan($client);
    $item = ContractItem::query()->where('contract_id', $contract->id)->sole();

    $this->patch("/contracts/{$contract->id}", [
        'client_id' => $client->id,
        'cycle' => 'yearly',
        'starts_on' => '2025-12-10',
        'auto_renew' => true,
        'lines' => [['id' => $item->id, 'service_id' => $service->id, 'description' => $item->description, 'quantity' => 20, 'unit_amount_cents' => 120_000]],
    ])->assertSessionHasNoErrors();

    expect($service->refresh()->details['mailbox_count'])->toBe(20)
        ->and($contract->refresh()->amount_cents)->toBe(2_400_000);

    $amended = ClientEvent::query()->where('type', ClientEventType::ContractAmended->value)->latest('id')->first();
    expect($amended->payload['lines']['changed'] ?? [])->not->toBeEmpty();
});

test('an edit saves its lines when the fields of a new contract are sent empty', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    [$service, $contract] = mailboxPlan($client);
    $item = ContractItem::query()->where('contract_id', $contract->id)->sole();

    // What ContractFormDialog.vue sends on an edit, plus the empty keys it used to send with it.
    $payload = [
        'type' => 'saas_renewal',
        'title' => '',
        'client_id' => $client->id,
        'supplier_id' => null,
        'category_id' => null,
        'cycle' => 'yearly',
        'starts_on' => '2025-12-10',
        'ends_on' => null,
        'auto_renew' => true,
        'notes' => '',
        'attachment' => null,
        'milestones' => [],
        'existing' => false,
        'current_period' => null,
        'paid_before_cents' => null,
        'paid_before_on' => null,
        'lines' => [
            ['id' => $item->id, 'service_id' => $service->id, 'description' => 'Mailboxes', 'quantity' => 25, 'unit_amount_cents' => 130_000],
            ['id' => null, 'service_id' => null, 'description' => 'Setup fee', 'quantity' => 1, 'unit_amount_cents' => 500_000],
        ],
    ];

    $this->patch("/contracts/{$contract->id}", $payload)->assertSessionHasNoErrors();

    expect($contract->refresh()->amount_cents)->toBe(3_750_000)
        ->and($item->refresh()->description)->toBe('Mailboxes')
        ->and($item->unit_amount_cents)->toBe(130_000)
        ->and($contract->items()->current()->count())->toBe(2);
    assertAmountsFollowLines();

    // Only a new contract can say how its current period was paid.
    $this->patch("/contracts/{$contract->id}", [...$payload, 'current_period' => 'unpaid'])->assertSessionHasErrors('current_period');
});

test('an edit from the contracts list changes the amount only, and its single line follows', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    // The keys ContractFormDialog.vue sends when the page gives it no lines.
    $payload = [
        'type' => 'saas_renewal',
        'title' => '',
        'client_id' => $client->id,
        'supplier_id' => null,
        'category_id' => null,
        'cycle' => 'yearly',
        'starts_on' => '2025-12-10',
        'ends_on' => null,
        'auto_renew' => true,
        'notes' => '',
        'attachment' => null,
        'amount_cents' => 7_500_000,
    ];
    $this->post('/contracts', $payload)->assertSessionHasNoErrors();
    $contract = Contract::query()->latest('id')->firstOrFail();

    $this->patch("/contracts/{$contract->id}", [...$payload, 'amount_cents' => 8_000_000])->assertSessionHasNoErrors();

    expect($contract->refresh()->amount_cents)->toBe(8_000_000)
        ->and($contract->items()->current()->sole()->unit_amount_cents)->toBe(8_000_000);
    assertAmountsFollowLines();
});

test('lines: a discount is allowed, a total at or below zero is not, and another client\'s service cannot be billed', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    [$service, $contract] = mailboxPlan($client);
    $item = ContractItem::query()->where('contract_id', $contract->id)->sole();
    $other = Service::query()->create([
        'client_id' => Client::factory()->create()->id,
        'service_type_id' => billingType(ServiceKind::Domain)->id,
        'kind' => ServiceKind::Domain,
        'name' => 'Domain – other.dz',
        'hostname' => 'other.dz',
        'status' => 'active',
        'managed_by' => 'us',
    ]);
    $payload = fn (array $lines): array => ['client_id' => $client->id, 'cycle' => 'yearly', 'starts_on' => '2025-12-10', 'auto_renew' => true, 'lines' => $lines];
    $kept = ['id' => $item->id, 'service_id' => $service->id, 'description' => $item->description, 'quantity' => 25, 'unit_amount_cents' => 120_000];

    $this->patch("/contracts/{$contract->id}", $payload([$kept, ['description' => 'Loyalty discount', 'quantity' => 1, 'unit_amount_cents' => -500_000]]))->assertSessionHasNoErrors();
    expect($contract->refresh()->amount_cents)->toBe(2_500_000);

    $this->patch("/contracts/{$contract->id}", $payload([$kept, ['description' => 'Everything free', 'quantity' => 1, 'unit_amount_cents' => -3_000_000]]))->assertSessionHasErrors('lines');
    $this->patch("/contracts/{$contract->id}", $payload([$kept, ['service_id' => $other->id, 'quantity' => 1, 'unit_amount_cents' => 100_000]]))->assertSessionHasErrors();

    expect($contract->refresh()->amount_cents)->toBe(2_500_000);
    assertAmountsFollowLines();
});

test('a new contract with lines bills their total and links its services', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = Service::query()->create([
        'client_id' => $client->id,
        'service_type_id' => billingType(ServiceKind::Domain)->id,
        'kind' => ServiceKind::Domain,
        'name' => 'Domain – example.dz',
        'hostname' => 'example.dz',
        'status' => 'active',
        'managed_by' => 'us',
    ]);

    $this->post('/contracts', [
        'type' => 'saas_renewal',
        'client_id' => $client->id,
        'title' => 'Website and domain',
        'cycle' => 'yearly',
        'starts_on' => '2026-12-03',
        'auto_renew' => true,
        'lines' => [
            ['service_id' => $domain->id, 'quantity' => 1, 'unit_amount_cents' => 250_000],
            ['description' => 'Set-up', 'quantity' => 1, 'unit_amount_cents' => 100_000],
        ],
    ])->assertSessionHasNoErrors();

    $contract = Contract::query()->sole();

    expect($contract->amount_cents)->toBe(350_000)
        ->and($contract->title)->toBe('Website and domain')
        ->and($contract->items()->pluck('description')->all())->toBe(['Domain – example.dz', 'Set-up']);

    assertAmountsFollowLines();
});

test('adjusting a due is for billing managers, with a reason, never below what was paid', function () {
    $office = Office::factory()->create();
    $owner = User::factory()->owner()->create();
    $account = Account::factory()->forOffice($office)->create(['opening_date' => '2025-01-01']);
    $this->actingAs($owner);
    $client = Client::factory()->create();
    [, $contract] = mailboxPlan($client);
    app(GenerateDues::class)->forContract($contract);
    $due = Due::query()->where('contract_id', $contract->id)->where('due_on', '2026-12-10')->sole();
    app(RecordPayment::class)->handle($owner, $due, new PaymentInput(1_000_000, $account->id, PaymentMethod::Cash, '2026-12-01', null, null, null, false));

    $this->patch("/dues/{$due->id}/amount", ['amount_cents' => 900_000, 'reason' => 'Fewer mailboxes'])->assertSessionHasErrors('amount_cents');
    $this->patch("/dues/{$due->id}/amount", ['amount_cents' => 2_000_000])->assertSessionHasErrors('reason');

    $this->actingAs(User::factory()->create(['role' => Role::Technical]));
    $this->patch("/dues/{$due->id}/amount", ['amount_cents' => 2_000_000, 'reason' => 'x'])->assertForbidden();

    expect($due->refresh()->amount_due_cents)->toBe(3_000_000);
});

test('scenario 6: a technician sees the service, its paid-through date and timeline, no amount, can activate it, cannot touch the contract', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $this->post("/clients/{$client->id}/services", [
        'service_type_id' => billingType(ServiceKind::Email)->id,
        'status' => 'in_progress',
        'hostname' => 'example.dz',
        'details' => ['mailbox_count' => 25],
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2025-12-10', 'quantity' => 25, 'unit_amount_cents' => 120_000],
    ])->assertSessionHasNoErrors();
    $service = Service::query()->sole();
    $contract = Contract::query()->sole();
    $account = Account::factory()->forOffice(Office::factory()->create())->create(['opening_date' => '2025-01-01']);
    $due = app(GenerateDues::class)->ensurePeriod($contract, CarbonImmutable::parse('2025-12-10'));
    app(RecordPayment::class)->handle($owner, $due, new PaymentInput(3_000_000, $account->id, PaymentMethod::Cash, '2025-12-15', null, null, null, false));

    $this->actingAsRole(Role::Technical);

    $response = $this->get("/services/{$service->id}")->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('services/Show')
        ->where('service.status', 'in_progress')
        ->where('service.details.mailbox_count', 25)
        ->where('service.paidThrough', '2026-12-09')
        ->where('canSeeMoney', false)
        ->where('billing.0.paidThrough', '2026-12-09')
        ->where('billing.0.amountCents', null)
        ->where('billing.0.lines', null)
        ->where('billing.0.nextDueOn', null)
        ->where('cost', null)
        ->where('transitions', fn ($transitions) => collect($transitions)->pluck('value')->contains('activate')));

    // No amount anywhere in what the page receives.
    $props = $response->viewData('page')['props'];
    $amounts = [];
    array_walk_recursive($props, function ($value, $key) use (&$amounts): void {
        if (is_string($key) && preg_match('/(cents|Cents|Formatted)$/', $key) && $value !== null) {
            $amounts[$key] = $value;
        }
    });
    expect($amounts)->toBe([]);

    $types = collect($this->getJson("/clients/{$client->id}/timeline?service={$service->id}")->assertOk()->json('events'))->pluck('type');
    expect($types)->toContain('service.ordered')
        ->and($types->filter(fn (string $type): bool => str_starts_with($type, 'due.') || str_starts_with($type, 'payment.')))->toBeEmpty();

    $this->post("/services/{$service->id}/status", ['transition' => 'activate'])->assertSessionHasNoErrors();
    expect($service->refresh()->status->value)->toBe('active');

    $item = ContractItem::query()->where('contract_id', $contract->id)->sole();
    $this->patch("/contracts/{$contract->id}", [
        'client_id' => $client->id,
        'cycle' => 'yearly',
        'starts_on' => '2025-12-10',
        'auto_renew' => true,
        'lines' => [['id' => $item->id, 'service_id' => $service->id, 'quantity' => 1, 'unit_amount_cents' => 1]],
    ])->assertForbidden();
    $this->patch("/dues/{$due->id}/amount", ['amount_cents' => 1, 'reason' => 'x'])->assertForbidden();
    expect($contract->refresh()->amount_cents)->toBe(3_000_000);
});

test('scenario 8 and BIL-05: paid through, computed from the schedule, including anchors at the end of a month', function () {
    $cases = [
        // [anchor, cycle, start of the paid period, expected last covered day]
        ['2026-06-15', Cycle::Yearly, '2026-06-15', '2027-06-14'],
        ['2026-01-31', Cycle::Monthly, '2026-02-28', '2026-03-30'],
        ['2026-01-31', Cycle::Monthly, '2026-03-31', '2026-04-29'],
        ['2026-01-30', Cycle::Monthly, '2026-02-28', '2026-03-29'],
        ['2026-01-29', Cycle::Monthly, '2026-02-28', '2026-03-28'],
        ['2028-02-29', Cycle::Yearly, '2029-02-28', '2030-02-27'],
        ['2026-11-30', Cycle::Quarterly, '2027-02-28', '2027-05-29'],
        // A period before the anchor (paid before Khazna) counts back on the same schedule.
        ['2026-06-15', Cycle::Yearly, '2025-06-15', '2026-06-14'],
    ];

    foreach ($cases as [$anchor, $cycle, $start, $expected]) {
        expect(PaidThrough::coveredUntil(CarbonImmutable::parse($anchor), $cycle, CarbonImmutable::parse($start))?->toDateString())
            ->toBe($expected, "{$anchor} {$cycle->value} {$start}");
    }

    expect(PaidThrough::coveredUntil(CarbonImmutable::parse('2026-06-15'), Cycle::Once, CarbonImmutable::parse('2026-06-15')))->toBeNull();
});

test('scenario 8 end to end: a yearly contract anchored on 15 Jun 2026 whose first due is paid', function () {
    $office = Office::factory()->create();
    $owner = User::factory()->owner()->create();
    $account = Account::factory()->forOffice($office)->create(['opening_date' => '2025-01-01']);
    $this->actingAs($owner);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-07-01 10:00:00', 'Africa/Algiers'));
    $client = Client::factory()->create();

    $this->post("/clients/{$client->id}/services", [
        'service_type_id' => billingType(ServiceKind::Domain)->id,
        'status' => 'active',
        'hostname' => 'example.dz',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-06-15', 'quantity' => 1, 'unit_amount_cents' => 250_000],
    ])->assertSessionHasNoErrors();
    $service = Service::query()->sole();
    $contract = Contract::query()->sole();
    $due = app(GenerateDues::class)->ensurePeriod($contract, CarbonImmutable::parse('2026-06-15'));

    expect(PaidThrough::forService($service))->toBeNull();

    app(RecordPayment::class)->handle($owner, $due, new PaymentInput(250_000, $account->id, PaymentMethod::Cash, '2026-06-20', null, null, null, false));

    expect(PaidThrough::forService($service)?->toDateString())->toBe('2027-06-14')
        ->and(PaidThrough::forContract($contract)?->toDateString())->toBe('2027-06-14');
});

test('a supplier line can point to a service; its yearly cost shows to the owner only (BIL-07)', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    [$service] = mailboxPlan($client);
    $supplier = Supplier::factory()->create(['name' => 'Google']);
    $cost = Contract::factory()->create([
        'type' => ContractType::RecurringCost,
        'direction' => Direction::Out,
        'client_id' => null,
        'supplier_id' => $supplier->id,
        'amount_cents' => 200_000,
        'cycle' => Cycle::Monthly,
    ]);
    ContractItem::query()->create(['contract_id' => $cost->id, 'service_id' => $service->id, 'description' => 'Workspace seats', 'quantity' => 1, 'unit_amount_cents' => 200_000, 'starts_on' => '2026-01-01']);

    $this->get("/services/{$service->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('cost.yearlyCents', 2_400_000)
        ->where('cost.rows.0.supplierName', 'Google'));

    $this->actingAsRole(Role::Finance);
    $this->get("/services/{$service->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('cost', null)
        ->where('billing.0.amountCents', 3_000_000));

    expect($owner->id)->toBeInt();
});
