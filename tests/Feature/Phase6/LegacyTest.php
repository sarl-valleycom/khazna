<?php

use App\Actions\Dues\GenerateDues;
use App\Actions\Payments\RecordPayment;
use App\Data\PaymentInput;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\Direction;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Account;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Office;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Legacy\LegacyServices;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function legacyType(ServiceKind $kind): ServiceType
{
    return ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();
}

/** A fingerprint of every row of a table, to prove the migration did not touch it. */
function legacyChecksum(string $table): string
{
    return md5(DB::table($table)->orderBy('id')->get()->toJson());
}

/** One client contract from before services, brought into the new model. */
function legacyService(int $amountCents = 5_000_000, string $clientName = 'Atlas Travel'): Service
{
    $client = Client::factory()->create(['name' => $clientName]);
    Contract::factory()->create(['client_id' => $client->id, 'amount_cents' => $amountCents, 'cycle' => Cycle::Yearly, 'starts_on' => '2025-03-01']);
    LegacyServices::run();

    return Service::query()->where('client_id', $client->id)->sole();
}

test('scenario 4: the migration gives every client contract a legacy service and a line, and changes no money', function () {
    $owner = User::factory()->owner()->create();
    $account = Account::factory()->forOffice(Office::factory()->create())->create(['opening_date' => '2025-01-01']);
    $clients = Client::factory()->count(8)->create();
    $statuses = [ContractStatus::Active, ContractStatus::Active, ContractStatus::Active, ContractStatus::Paused, ContractStatus::Canceled];

    $contracts = collect(range(0, 30))->map(fn (int $i): Contract => Contract::factory()->create([
        'client_id' => $clients[$i % 8]->id,
        'type' => $i === 30 ? ContractType::CustomProject : ContractType::SaasRenewal,
        'amount_cents' => 100_000 * ($i + 1),
        'cycle' => $i === 30 ? Cycle::Once : Cycle::Yearly,
        'starts_on' => '2026-0'.(1 + $i % 9).'-15',
        'status' => $statuses[$i % 5],
        'ends_on' => $statuses[$i % 5] === ContractStatus::Canceled ? '2026-10-31' : null,
    ]));
    $supplier = Supplier::factory()->create();
    $cost = Contract::factory()->create([
        'type' => ContractType::RecurringCost,
        'direction' => Direction::Out,
        'client_id' => null,
        'supplier_id' => $supplier->id,
        'amount_cents' => 450_000,
        'cycle' => Cycle::Monthly,
    ]);

    // Money already on the books: dues, two payments, their ledger entries.
    $generate = app(GenerateDues::class);
    $paid = $contracts->filter(fn (Contract $contract): bool => $contract->status === ContractStatus::Active)->take(2);

    foreach ($paid as $contract) {
        $due = $generate->ensurePeriod($contract, CarbonImmutable::parse($contract->starts_on->toDateString()));
        app(RecordPayment::class)->handle($owner, $due, new PaymentInput($contract->amount_cents, $account->id, PaymentMethod::Cash, '2026-10-01', null, null, null, false));
    }

    $generate->handle();
    $amounts = Contract::query()->orderBy('id')->pluck('amount_cents', 'id')->all();
    $checksums = ['dues' => legacyChecksum('dues'), 'payments' => legacyChecksum('payments'), 'account_entries' => legacyChecksum('account_entries')];
    expect(DB::table('payments')->count())->toBe(2)
        ->and(DB::table('account_entries')->count())->toBeGreaterThanOrEqual(2);

    expect(LegacyServices::run())->toBe(['services' => 31, 'lines' => 32]);

    expect(Service::query()->where('is_legacy', true)->count())->toBe(31)
        ->and(ContractItem::query()->whereNotNull('service_id')->count())->toBe(31)
        ->and(Contract::query()->orderBy('id')->pluck('amount_cents', 'id')->all())->toBe($amounts)
        ->and(['dues' => legacyChecksum('dues'), 'payments' => legacyChecksum('payments'), 'account_entries' => legacyChecksum('account_entries')])->toBe($checksums);

    // Every contract bills exactly its one line, the supplier's has no service.
    foreach (Contract::query()->with('items')->get() as $contract) {
        expect($contract->items)->toHaveCount(1)
            ->and($contract->items->first()->amount_cents)->toBe($contract->amount_cents);
    }

    expect(ContractItem::query()->where('contract_id', $cost->id)->sole()->service_id)->toBeNull();

    // The service follows its contract's status, and goes live on the contract's start.
    $byContract = fn (Contract $contract): Service => Service::query()->findOrFail(ContractItem::query()->where('contract_id', $contract->id)->sole()->service_id);
    expect($byContract($contracts[0])->status)->toBe(ServiceStatus::Active)
        ->and($byContract($contracts[0])->activated_on->toDateString())->toBe('2026-01-15')
        ->and($byContract($contracts[3])->status)->toBe(ServiceStatus::Suspended)
        ->and($byContract($contracts[4])->status)->toBe(ServiceStatus::Ended)
        ->and($byContract($contracts[4])->ended_on->toDateString())->toBe('2026-10-31')
        ->and($byContract($contracts[0])->statusChanges()->count())->toBe(1)
        ->and($byContract($contracts[4])->statusChanges()->count())->toBe(2);

    // Safe to run again.
    expect(LegacyServices::run())->toBe(['services' => 0, 'lines' => 0])
        ->and(Service::query()->count())->toBe(31);
});

test('classifying a legacy service gives it its real type and name, once (LEG-02)', function () {
    $this->actingAsRole(Role::Owner);
    $service = legacyService();

    $this->get('/services/classify')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('services/Classify')
        ->has('rows', 1)
        ->where('rows.0.id', $service->id)
        ->where('rows.0.amountCents', 5_000_000)
        ->where('rows.0.anchorOn', '2025-03-01')
        ->where('rows.0.splittable', true));

    $this->post('/services/classify', ['rows' => [[
        'service_id' => $service->id,
        'parts' => [['service_type_id' => legacyType(ServiceKind::Website)->id, 'name' => '', 'target' => 'https://www.Atlas-Travel.dz/']],
    ]]])->assertSessionHasNoErrors();

    $service->refresh();
    expect($service->is_legacy)->toBeFalse()
        ->and($service->kind)->toBe(ServiceKind::Website)
        ->and($service->hostname)->toBe('atlas-travel.dz')
        ->and($service->name)->toBe(ServiceKind::Website->label().' – atlas-travel.dz')
        ->and(ContractItem::query()->where('service_id', $service->id)->sole()->amount_cents)->toBe(5_000_000);

    $event = ClientEvent::query()->where('type', ClientEventType::ServiceChanged->value)->sole();
    expect($event->service_id)->toBe($service->id);

    // Already done: a second save is refused, and the screen is empty.
    $this->post('/services/classify', ['rows' => [[
        'service_id' => $service->id,
        'parts' => [['service_type_id' => legacyType(ServiceKind::Hosting)->id, 'target' => 'atlas-travel.dz']],
    ]]])->assertSessionHasErrors('rows.0');
    $this->get('/services/classify')->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 0));
});

test('classification is for catalog managers', function () {
    $service = legacyService();

    foreach ([Role::Finance, Role::AccountManager, Role::Technical] as $role) {
        $this->actingAsRole($role);
        $this->get('/services/classify')->assertForbidden();
        $this->post('/services/classify', ['rows' => [['service_id' => $service->id, 'parts' => [['service_type_id' => legacyType(ServiceKind::Website)->id]]]]])->assertForbidden();
    }

    expect($service->refresh()->is_legacy)->toBeTrue();
});

test('scenario 5: a split into website and hosting is refused unless the parts add up to the contract amount', function () {
    $this->actingAsRole(Role::Owner);
    $service = legacyService(5_000_000);
    $contract = Contract::query()->sole();
    $parts = fn (int $website, int $hosting): array => ['rows' => [[
        'service_id' => $service->id,
        'parts' => [
            ['service_type_id' => legacyType(ServiceKind::Website)->id, 'target' => 'atlas-travel.dz', 'amount_cents' => $website],
            ['service_type_id' => legacyType(ServiceKind::Hosting)->id, 'target' => 'atlas-travel.dz', 'amount_cents' => $hosting],
        ],
    ]]];

    $this->post('/services/classify', $parts(3_000_000, 1_000_000))->assertSessionHasErrors('rows.0');

    expect($service->refresh()->is_legacy)->toBeTrue()
        ->and(Service::query()->count())->toBe(1)
        ->and(ContractItem::query()->where('contract_id', $contract->id)->count())->toBe(1);

    $this->post('/services/classify', $parts(3_000_000, 2_000_000))->assertSessionHasNoErrors();

    $hosting = Service::query()->where('kind', ServiceKind::Hosting->value)->sole();
    $lines = ContractItem::query()->where('contract_id', $contract->id)->current()->orderBy('position')->get();

    expect($service->refresh()->is_legacy)->toBeFalse()
        ->and($service->kind)->toBe(ServiceKind::Website)
        ->and($hosting->is_legacy)->toBeFalse()
        ->and($hosting->status)->toBe(ServiceStatus::Active)
        ->and($hosting->activated_on->toDateString())->toBe('2025-03-01')
        ->and($lines->map(fn (ContractItem $line): array => [$line->service_id, $line->amount_cents])->all())->toBe([
            [$service->id, 3_000_000],
            [$hosting->id, 2_000_000],
        ])
        ->and($contract->refresh()->amount_cents)->toBe(5_000_000);
});

test('the data quality page lists services left to classify and lines without a service (LEG-04)', function () {
    $this->actingAsRole(Role::Owner);
    $service = legacyService();
    $client = Client::factory()->create();
    $this->post('/contracts', [
        'type' => 'saas_renewal',
        'client_id' => $client->id,
        'cycle' => 'monthly',
        'starts_on' => '2026-12-03',
        'auto_renew' => true,
        'lines' => [['description' => 'Support', 'quantity' => 1, 'unit_amount_cents' => 100_000]],
    ])->assertSessionHasNoErrors();
    $support = ContractItem::query()->where('description', 'Support')->sole();

    $this->get('/clients/data-quality')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canClassify', true)
        ->has('legacyServices', 1)
        ->where('legacyServices.0.id', $service->id)
        ->has('unlinkedLines', 1)
        ->where('unlinkedLines.0.id', $support->id));

    $this->actingAsRole(Role::AccountManager);
    $this->get('/clients/data-quality')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canClassify', false)
        ->has('legacyServices', 1)
        ->has('unlinkedLines', 1));
});
