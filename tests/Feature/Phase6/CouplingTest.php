<?php

use App\Actions\Clients\DeleteClient;
use App\Enums\ClientEventType;
use App\Enums\ClientLifecycle;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\Direction;
use App\Enums\Role;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Category;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Legacy\LegacyServices;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function couplingType(ServiceKind $kind): ServiceType
{
    return ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();
}

/** A service added through the form, billed on a new yearly contract when a price is given. */
function couplingService(Client $client, ServiceKind $kind, array $overrides = [], ?int $unitCents = null, int $quantity = 1): Service
{
    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => couplingType($kind)->id,
        'status' => 'active',
        'hostname' => $kind->usesHostname() ? 'example.dz' : null,
        ...($unitCents !== null ? ['billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-06-10', 'quantity' => $quantity, 'unit_amount_cents' => $unitCents]] : []),
        ...$overrides,
    ])->assertSessionHasNoErrors();

    return Service::query()->latest('id')->firstOrFail();
}

function couplingContractOf(Service $service): Contract
{
    return Contract::query()->findOrFail(ContractItem::query()->where('service_id', $service->id)->current()->sole()->contract_id);
}

/**
 * The events written since the given id, which must all belong to one batch.
 *
 * @return list<string>
 */
function couplingEventsAfter(int $afterId): array
{
    $events = ClientEvent::query()->where('id', '>', $afterId)->orderBy('id')->get(['type', 'batch_uuid']);
    expect($events->pluck('batch_uuid')->unique()->count())->toBe(1);

    return $events->pluck('type')->map(fn ($type): string => $type instanceof ClientEventType ? $type->value : (string) $type)->all();
}

test('canceling a contract proposes ending the services only it pays for, and the client becomes former', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = couplingService($client, ServiceKind::Website, unitCents: 1_200_000);
    $contract = couplingContractOf($site);
    // A domain the client pays elsewhere is not proposed.
    $domain = couplingService($client, ServiceKind::Domain, unitCents: 250_000);
    $domainContract = couplingContractOf($domain);
    ContractItem::query()->create(['contract_id' => $contract->id, 'service_id' => $domain->id, 'description' => 'Domain', 'quantity' => 1, 'unit_amount_cents' => 0, 'starts_on' => '2026-06-10']);

    $this->get("/contracts/{$contract->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('cancelServices', [['id' => $site->id, 'name' => $site->name]]));
    $this->get('/contracts')->assertInertia(fn (AssertableInertia $page) => $page
        ->where("cancelServices.{$contract->id}", [['id' => $site->id, 'name' => $site->name]]));

    $before = (int) ClientEvent::query()->max('id');
    $this->patch("/contracts/{$contract->id}/status", ['status' => 'canceled', 'reason' => 'Not renewed', 'end_services' => true])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, $site->name));

    $site->refresh();
    expect($site->status)->toBe(ServiceStatus::Ended)
        ->and($site->end_reason)->toBe(ServiceEndReason::NotRenewed)
        ->and($domain->refresh()->status)->toBe(ServiceStatus::Active)
        ->and(couplingEventsAfter($before))->toBe(['contract.status_changed', 'service.ended']);

    // With the domain's own contract canceled too, nothing is live: the client is former.
    $before = (int) ClientEvent::query()->max('id');
    $this->patch("/contracts/{$domainContract->id}/status", ['status' => 'canceled', 'reason' => 'Not renewed', 'end_services' => true])->assertSessionHasNoErrors();

    expect($domain->refresh()->status)->toBe(ServiceStatus::Ended)
        ->and($client->refresh()->lifecycle)->toBe(ClientLifecycle::Former)
        ->and(couplingEventsAfter($before))->toBe(['contract.status_changed', 'service.ended', 'client.lifecycle_changed']);
});

test('a legacy client whose only contract is canceled becomes former once its service is ended with it', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create(['lifecycle' => ClientLifecycle::Active]);
    $contract = Contract::factory()->create(['client_id' => $client->id, 'cycle' => Cycle::Yearly, 'starts_on' => '2025-03-01']);
    LegacyServices::run();

    $this->patch("/contracts/{$contract->id}/status", ['status' => 'canceled', 'reason' => 'Moved away', 'end_services' => true])->assertSessionHasNoErrors();

    expect(Service::query()->sole()->status)->toBe(ServiceStatus::Ended)
        ->and($client->refresh()->lifecycle)->toBe(ClientLifecycle::Former);
});

test('canceling without ending, or as someone who cannot manage services, leaves them live and says so', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = couplingService($client, ServiceKind::Website, unitCents: 1_200_000);
    $contract = couplingContractOf($site);

    $this->actingAsRole(Role::Finance);
    $this->get("/contracts/{$contract->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('cancelServices', []));

    $this->patch("/contracts/{$contract->id}/status", ['status' => 'canceled', 'reason' => 'Not renewed', 'end_services' => true])
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'still live'));

    expect($site->refresh()->status)->toBe(ServiceStatus::Active)
        ->and($contract->refresh()->status)->toBe(ContractStatus::Canceled)
        ->and($client->refresh()->lifecycle)->toBe(ClientLifecycle::Active);
});

test('a service whose contract only adds a discount besides it is its sole service, and ends cleanly', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $hosting = couplingService($client, ServiceKind::Hosting, unitCents: 1_200_000);
    $contract = couplingContractOf($hosting);
    ContractItem::query()->create(['contract_id' => $contract->id, 'description' => 'Loyalty discount', 'quantity' => 1, 'unit_amount_cents' => -100_000, 'starts_on' => '2026-06-10']);

    $this->get("/services/{$hosting->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('billing.0.soleService', true));

    $this->post("/services/{$hosting->id}/status", ['transition' => 'end', 'end_reason' => 'canceled_by_client', 'cancel_contract' => true])->assertSessionHasNoErrors();

    expect($hosting->refresh()->status)->toBe(ServiceStatus::Ended)
        ->and($contract->refresh()->status)->toBe(ContractStatus::Canceled);
});

test('a client with a live service cannot be deleted', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = couplingService($client, ServiceKind::Domain);

    expect(fn () => app(DeleteClient::class)->handle($client))->toThrow(ValidationException::class);

    $this->post("/services/{$domain->id}/status", ['transition' => 'end', 'end_reason' => 'not_renewed'])->assertSessionHasNoErrors();
    app(DeleteClient::class)->handle($client);

    expect($client->refresh()->trashed())->toBeTrue();
});

test('the mailbox count moves only the per-mailbox line of subscriptions, never a project or a setup fee', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $email = couplingService($client, ServiceKind::Email, ['details' => ['mailbox_count' => 25]], unitCents: 120_000, quantity: 25);
    $plan = couplingContractOf($email);
    ContractItem::query()->create(['contract_id' => $plan->id, 'service_id' => $email->id, 'description' => 'Email set-up', 'quantity' => 1, 'unit_amount_cents' => 500_000, 'starts_on' => '2026-06-10']);
    $project = Contract::factory()->create(['client_id' => $client->id, 'type' => ContractType::CustomProject, 'cycle' => Cycle::Once, 'amount_cents' => 600_000]);
    ContractItem::query()->create(['contract_id' => $project->id, 'service_id' => $email->id, 'description' => 'Email in the website project', 'quantity' => 5, 'unit_amount_cents' => 120_000, 'starts_on' => '2026-06-10']);

    $this->patch("/services/{$email->id}", ['details' => ['mailbox_count' => 30]])->assertSessionHasNoErrors();

    $quantities = fn (Contract $contract): array => ContractItem::query()->where('contract_id', $contract->id)->current()->orderBy('id')->pluck('quantity')->all();
    expect($email->refresh()->details['mailbox_count'])->toBe(30)
        ->and($quantities($plan))->toBe([30, 1])
        ->and($plan->refresh()->amount_cents)->toBe(30 * 120_000 + 500_000)
        ->and($quantities($project))->toBe([5])
        ->and($project->refresh()->amount_cents)->toBe(600_000);
});

test('a supplier\'s seat count is a cost: changing it leaves the client\'s mailbox count alone', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $email = couplingService($client, ServiceKind::Email, ['details' => ['mailbox_count' => 25]]);
    $category = Category::factory()->create();
    $cost = Contract::factory()->create(['type' => ContractType::RecurringCost, 'direction' => Direction::Out, 'client_id' => null, 'supplier_id' => Supplier::factory()->create()->id, 'category_id' => $category->id, 'cycle' => Cycle::Monthly, 'amount_cents' => 30 * 10_000, 'starts_on' => '2026-01-01']);
    $seats = ContractItem::query()->create(['contract_id' => $cost->id, 'service_id' => $email->id, 'description' => 'Seats', 'quantity' => 30, 'unit_amount_cents' => 10_000, 'starts_on' => '2026-01-01']);

    $this->patch("/contracts/{$cost->id}", [
        'type' => 'recurring_cost',
        'supplier_id' => $cost->supplier_id,
        'category_id' => $category->id,
        'cycle' => 'monthly',
        'starts_on' => '2026-01-01',
        'auto_renew' => true,
        'lines' => [['id' => $seats->id, 'service_id' => $email->id, 'description' => 'Seats', 'quantity' => 32, 'unit_amount_cents' => 10_000]],
    ])->assertSessionHasNoErrors();

    expect($cost->refresh()->amount_cents)->toBe(320_000)
        ->and($email->refresh()->details['mailbox_count'])->toBe(25);
});

test('editing a service: an emptied name takes the suggestion, and a withdrawn product cannot be chosen', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = couplingService($client, ServiceKind::Domain, ['name' => 'Main domain']);

    $this->patch("/services/{$domain->id}", ['name' => ''])->assertSessionHasNoErrors();
    expect($domain->refresh()->name)->toBe(ServiceKind::Domain->label().' – example.dz');

    $withdrawn = ServiceType::query()->create([...couplingType(ServiceKind::Domain)->only(['kind', 'default_cycle', 'unit_label']), 'name' => 'Old registrar', 'active' => false, 'position' => 99]);
    $this->patch("/services/{$domain->id}", ['service_type_id' => $withdrawn->id])->assertSessionHasErrors('service_type_id');
    $legacy = ServiceType::query()->where('name', 'Legacy subscription')->sole();
    $this->patch("/services/{$domain->id}", ['service_type_id' => $legacy->id])->assertSessionHasErrors('service_type_id');

    expect($domain->refresh()->service_type_id)->toBe(couplingType(ServiceKind::Domain)->id);
});

test('status dates: resuming clears the suspension, a change cannot predate the last one, and an order is dated when it started', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = couplingService($client, ServiceKind::Website, ['since' => '2026-10-01']);

    expect($site->ordered_on->toDateString())->toBe('2026-10-01')
        ->and($site->activated_on->toDateString())->toBe('2026-10-01');

    $this->post("/services/{$site->id}/status", ['transition' => 'end', 'end_reason' => 'other', 'effective_on' => '2026-09-01'])->assertSessionHasErrors('effective_on');

    $this->post("/services/{$site->id}/status", ['transition' => 'suspend', 'reason' => 'Unpaid', 'effective_on' => '2026-11-01'])->assertSessionHasNoErrors();
    expect($site->refresh()->suspended_on->toDateString())->toBe('2026-11-01');

    $this->post("/services/{$site->id}/status", ['transition' => 'resume', 'effective_on' => '2026-11-10'])->assertSessionHasNoErrors();
    expect($site->refresh()->suspended_on)->toBeNull()
        ->and($site->status)->toBe(ServiceStatus::Active);
});

test('the services of a deleted client cannot be changed', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = couplingService($client, ServiceKind::Domain);
    $client->delete();

    $this->post("/services/{$domain->id}/assign", ['user_id' => User::query()->value('id')])->assertForbidden();
    $this->post("/services/{$domain->id}/status", ['transition' => 'suspend', 'reason' => 'x'])->assertForbidden();
});
