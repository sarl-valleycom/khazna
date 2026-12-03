<?php

use App\Actions\Dues\GenerateDues;
use App\Enums\ClientEventType;
use App\Enums\ClientLifecycle;
use App\Enums\ContractStatus;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Enums\Role;
use App\Enums\ServiceEndReason;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Service;
use App\Models\ServiceStatusChange;
use App\Models\ServiceType;
use App\Models\User;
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

function catalogType(ServiceKind $kind): ServiceType
{
    return ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();
}

/** Adds a service through the form, as a person would. */
function addService(Client $client, ServiceKind $kind, array $overrides = []): Service
{
    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => catalogType($kind)->id,
        'status' => 'active',
        'managed_by' => 'us',
        ...$overrides,
    ])->assertSessionHasNoErrors()->assertStatus(303);

    return Service::query()->latest('id')->firstOrFail();
}

/** @return list<string> */
function serviceEventTypes(?string $batch = null): array
{
    return ClientEvent::query()
        ->when($batch !== null, fn ($query) => $query->where('batch_uuid', $batch))
        ->orderBy('id')
        ->pluck('type')
        ->map(fn ($type): string => $type instanceof ClientEventType ? $type->value : (string) $type)
        ->all();
}

test('the catalog is seeded with one entry per kind and an inactive legacy entry', function () {
    expect(ServiceType::query()->where('active', true)->count())->toBe(count(ServiceKind::cases()))
        ->and(ServiceType::legacy()->active)->toBeFalse()
        ->and(catalogType(ServiceKind::Domain)->default_cycle)->toBe(Cycle::Yearly)
        ->and(catalogType(ServiceKind::Email)->unit_label)->toBe('mailbox')
        ->and(catalogType(ServiceKind::AndroidApp)->default_cycle)->toBeNull()
        ->and(catalogType(ServiceKind::AndroidApp)->warranty_months)->toBe(3);
});

test('the catalog is managed by the owner only; a deactivated product stays on its services and leaves the form', function () {
    $this->actingAsRole(Role::Technical);
    $this->get('/catalog')->assertForbidden();

    $this->actingAsRole(Role::Owner);
    $this->get('/catalog')->assertOk();

    $this->post('/catalog', ['kind' => 'email', 'name' => 'Google Workspace', 'default_cycle' => 'yearly', 'default_unit_amount_cents' => 120_000, 'unit_label' => 'mailbox'])
        ->assertSessionHasNoErrors();
    $workspace = ServiceType::query()->where('name', 'Google Workspace')->sole();

    $client = Client::factory()->create();
    $service = addService($client, ServiceKind::Email, ['service_type_id' => $workspace->id, 'hostname' => 'example.dz']);

    $this->patch("/catalog/{$workspace->id}", ['name' => 'Google Workspace', 'active' => false])->assertSessionHasNoErrors();

    expect($service->refresh()->service_type_id)->toBe($workspace->id);

    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('serviceForm.types', fn ($types) => collect($types)->doesntContain(fn ($type) => $type['id'] === $workspace->id)));

    $this->post("/clients/{$client->id}/services", ['service_type_id' => $workspace->id, 'status' => 'active'])
        ->assertSessionHasErrors('service_type_id');

    // The legacy entry keeps its name and stays inactive.
    $legacy = ServiceType::legacy();
    $this->patch("/catalog/{$legacy->id}", ['name' => 'Something else', 'active' => true]);
    expect($legacy->refresh()->name)->toBe('Legacy subscription')->and($legacy->active)->toBeFalse();
});

test('scenario 1: an email plan per mailbox on a new yearly contract, in one batch', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create(['lifecycle' => ClientLifecycle::Prospect]);
    $this->post('/catalog', ['kind' => 'email', 'name' => 'Google Workspace', 'default_cycle' => 'yearly', 'default_unit_amount_cents' => 120_000, 'unit_label' => 'mailbox']);
    $workspace = ServiceType::query()->where('name', 'Google Workspace')->sole();

    $service = addService($client, ServiceKind::Email, [
        'service_type_id' => $workspace->id,
        'hostname' => 'https://www.Example.dz/',
        'details' => ['provider' => 'google_workspace', 'mailbox_count' => 25],
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-12-03', 'quantity' => 25, 'unit_amount_cents' => 120_000],
    ]);

    $contract = Contract::query()->sole();
    $item = ContractItem::query()->sole();

    expect($service->name)->toBe('Email – example.dz')
        ->and($service->hostname)->toBe('example.dz')
        ->and($service->reference)->toBe(sprintf('S-%04d', $service->id))
        ->and($service->status)->toBe(ServiceStatus::Active)
        ->and($contract->amount_cents)->toBe(3_000_000)
        ->and($contract->cycle)->toBe(Cycle::Yearly)
        ->and($contract->title)->toBe('Email – example.dz')
        ->and($item->service_id)->toBe($service->id)
        ->and($item->quantity)->toBe(25)
        ->and($item->unit_amount_cents)->toBe(120_000)
        ->and($client->refresh()->lifecycle)->toBe(ClientLifecycle::Active);

    app(GenerateDues::class)->handle();
    expect(Due::query()->where('contract_id', $contract->id)->pluck('amount_due_cents')->unique()->all())->toBe([3_000_000]);

    $ordered = ClientEvent::query()->where('type', ClientEventType::ServiceOrdered->value)->sole();
    expect(serviceEventTypes($ordered->batch_uuid))->toContain('service.ordered', 'contract.created')
        ->and($ordered->service_id)->toBe($service->id)
        ->and($ordered->actor_id)->toBe($owner->id);
});

test('domains are normalized, identifiers checked per kind, and unknown details refused', function () {
    $this->actingAsRole(Role::Technical);
    $client = Client::factory()->create();

    $domain = addService($client, ServiceKind::Domain, ['hostname' => 'HTTP://WWW.Exemple.DZ./path?x=1']);
    expect($domain->hostname)->toBe('exemple.dz');

    $this->post("/clients/{$client->id}/services", ['service_type_id' => catalogType(ServiceKind::Domain)->id, 'status' => 'active', 'hostname' => 'not a domain'])
        ->assertSessionHasErrors('hostname');
    $this->post("/clients/{$client->id}/services", ['service_type_id' => catalogType(ServiceKind::AndroidApp)->id, 'status' => 'active', 'identifier' => 'not-a-package'])
        ->assertSessionHasErrors('identifier');
    $this->post("/clients/{$client->id}/services", ['service_type_id' => catalogType(ServiceKind::Domain)->id, 'status' => 'active', 'hostname' => 'example.dz', 'details' => ['password' => 'x']])
        ->assertSessionHasErrors('details.password');

    $app = addService($client, ServiceKind::AndroidApp, ['name' => 'Example (Android)', 'identifier' => 'com.Example.app']);
    expect($app->identifier)->toBe('com.Example.app')->and($app->hostname)->toBeNull();
});

test('every kind\'s form fields match its validation rules', function () {
    foreach (ServiceKind::cases() as $kind) {
        $class = $kind->detailsClass();
        $fields = array_column($class::fields(), 'key');
        $rules = array_values(array_filter(array_keys($class::inputRules()), fn (string $key): bool => ! str_contains($key, '.')));

        expect($fields)->toEqualCanonicalizing($rules, "{$kind->value} fields and rules differ");
    }
});

test('the status machine refuses impossible steps and dates in the future, and records each step', function () {
    $this->actingAsRole(Role::Technical);
    $client = Client::factory()->create();
    $service = addService($client, ServiceKind::Website, ['status' => 'pending', 'hostname' => 'example.dz']);

    $this->post("/services/{$service->id}/status", ['transition' => 'resume'])->assertSessionHasErrors('transition');
    $this->post("/services/{$service->id}/status", ['transition' => 'start', 'effective_on' => '2026-12-04'])->assertSessionHasErrors('effective_on');
    $this->post("/services/{$service->id}/status", ['transition' => 'suspend'])->assertSessionHasErrors();

    $this->post("/services/{$service->id}/status", ['transition' => 'start', 'effective_on' => '2026-11-20'])->assertSessionHasNoErrors();
    $this->post("/services/{$service->id}/status", ['transition' => 'activate', 'effective_on' => '2026-12-01'])->assertSessionHasNoErrors();
    $this->post("/services/{$service->id}/status", ['transition' => 'suspend', 'reason' => 'Unpaid'])->assertSessionHasNoErrors();
    $this->post("/services/{$service->id}/status", ['transition' => 'end'])->assertSessionHasErrors('end_reason');
    $this->post("/services/{$service->id}/status", ['transition' => 'end', 'end_reason' => 'other', 'effective_on' => '2026-11-25'])->assertSessionHasErrors('effective_on');

    $service->refresh();

    expect($service->status)->toBe(ServiceStatus::Suspended)
        // Recorded as ordered today, but work began on 20 Nov: it was ordered by then.
        ->and($service->ordered_on?->toDateString())->toBe('2026-11-20')
        ->and($service->started_on?->toDateString())->toBe('2026-11-20')
        ->and($service->activated_on?->toDateString())->toBe('2026-12-01')
        // The website product has three months of warranty, from go-live.
        ->and($service->warranty_until?->toDateString())->toBe('2027-03-01')
        ->and(ServiceStatusChange::query()->where('service_id', $service->id)->pluck('to_status')->map->value->all())
        ->toBe(['pending', 'in_progress', 'active', 'suspended'])
        ->and(serviceEventTypes())->toContain('service.ordered', 'service.started', 'service.activated', 'service.suspended');
});

test('scenario 3: ending the only line of a contract cancels it, its future dues, and the client becomes former, in one batch', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $service = addService($client, ServiceKind::Hosting, [
        'hostname' => 'example.dz',
        'billing' => ['mode' => 'new', 'cycle' => 'monthly', 'starts_on' => '2026-11-03', 'quantity' => 1, 'unit_amount_cents' => 500_000],
    ]);
    $contract = Contract::query()->sole();
    app(GenerateDues::class)->forContract($contract, CarbonImmutable::parse('2027-01-10'));
    $future = Due::query()->where('contract_id', $contract->id)->where('due_on', '>', '2026-12-03')->get();
    expect($future)->not->toBeEmpty();

    $this->post("/services/{$service->id}/status", ['transition' => 'end', 'end_reason' => 'canceled_by_client', 'cancel_contract' => true])
        ->assertSessionHasNoErrors();

    $ended = ClientEvent::query()->where('type', ClientEventType::ServiceEnded->value)->sole();

    expect($service->refresh()->status)->toBe(ServiceStatus::Ended)
        ->and($service->end_reason)->toBe(ServiceEndReason::CanceledByClient)
        ->and($contract->refresh()->status)->toBe(ContractStatus::Canceled)
        ->and($future->every(fn (Due $due) => $due->refresh()->status === DueStatus::Canceled))->toBeTrue()
        ->and($client->refresh()->lifecycle)->toBe(ClientLifecycle::Former)
        ->and(serviceEventTypes($ended->batch_uuid))->toContain('service.ended', 'contract.status_changed', 'client.lifecycle_changed');
});

test('ending a service that shares its contract only removes its line; unchecked, nothing changes', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $hosting = addService($client, ServiceKind::Hosting, [
        'hostname' => 'example.dz',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-11-03', 'quantity' => 1, 'unit_amount_cents' => 800_000],
    ]);
    $contract = Contract::query()->sole();
    $domain = addService($client, ServiceKind::Domain, [
        'hostname' => 'example.dz',
        'billing' => ['mode' => 'existing', 'contract_id' => $contract->id, 'quantity' => 1, 'unit_amount_cents' => 200_000],
    ]);
    expect($contract->refresh()->amount_cents)->toBe(1_000_000);

    $this->post("/services/{$domain->id}/status", ['transition' => 'end', 'end_reason' => 'not_renewed'])->assertSessionHasNoErrors();

    expect($contract->refresh()->status)->toBe(ContractStatus::Active)
        ->and($contract->amount_cents)->toBe(800_000)
        ->and(ContractItem::query()->where('service_id', $domain->id)->sole()->ends_on?->toDateString())->toBe('2026-12-03');

    // The hosting is now alone; ending it without confirming keeps the contract.
    $this->post("/services/{$hosting->id}/status", ['transition' => 'end', 'end_reason' => 'other', 'cancel_contract' => false])->assertSessionHasNoErrors();
    expect($contract->refresh()->status)->toBe(ContractStatus::Active)->and($contract->amount_cents)->toBe(800_000);
});

test('scenario 7: a reactivated domain shows the gap in its history and brings the client back', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = addService($client, ServiceKind::Domain, ['hostname' => 'example.dz', 'since' => '2026-01-10']);

    $this->post("/services/{$domain->id}/status", ['transition' => 'end', 'end_reason' => 'not_renewed', 'effective_on' => '2026-06-01'])->assertSessionHasNoErrors();
    expect($client->refresh()->lifecycle)->toBe(ClientLifecycle::Former);

    $this->post("/services/{$domain->id}/status", ['transition' => 'reactivate', 'reason' => 'Renewed after all'])->assertSessionHasNoErrors();

    $history = ServiceStatusChange::query()->where('service_id', $domain->id)->orderBy('id')->get();

    expect($history->map(fn ($change) => [$change->to_status->value, $change->effective_on->toDateString()])->all())->toBe([
        ['active', '2026-01-10'],
        ['ended', '2026-06-01'],
        ['active', '2026-12-03'],
    ])
        ->and($domain->refresh()->status)->toBe(ServiceStatus::Active)
        ->and($domain->end_reason)->toBeNull()
        ->and($client->refresh()->lifecycle)->toBe(ClientLifecycle::Active)
        ->and(serviceEventTypes())->toContain('service.reactivated');

    $this->post("/services/{$domain->id}/status", ['transition' => 'reactivate'])->assertSessionHasErrors();
});

test('a replacement takes over the billing at the same price and ends the old service', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $old = addService($client, ServiceKind::Hosting, [
        'hostname' => 'example.dz',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-11-03', 'quantity' => 1, 'unit_amount_cents' => 900_000],
    ]);
    $contract = Contract::query()->sole();

    $this->post("/services/{$old->id}/replace", [
        'service_type_id' => catalogType(ServiceKind::Hosting)->id,
        'name' => 'VPS – example.dz',
        'hostname' => 'example.dz',
        'status' => 'active',
        'move_billing' => true,
    ])->assertSessionHasNoErrors();

    $new = Service::query()->where('name', 'VPS – example.dz')->sole();
    $current = $contract->items()->current()->get();

    expect($old->refresh()->status)->toBe(ServiceStatus::Ended)
        ->and($old->end_reason)->toBe(ServiceEndReason::Replaced)
        ->and($old->replaced_by_service_id)->toBe($new->id)
        ->and($contract->refresh()->status)->toBe(ContractStatus::Active)
        ->and($contract->amount_cents)->toBe(900_000)
        ->and($current->pluck('service_id')->all())->toBe([$new->id])
        ->and(serviceEventTypes())->toContain('service.replaced');
});

test('editing writes service.changed for tracked fields only', function () {
    $this->actingAsRole(Role::Technical);
    $client = Client::factory()->create();
    $hosting = addService($client, ServiceKind::Hosting, ['hostname' => 'example.dz', 'details' => ['plan' => 'Basic']]);
    $before = ClientEvent::query()->where('type', ClientEventType::ServiceChanged->value)->count();

    $this->patch("/services/{$hosting->id}", ['description' => 'Runs the shop', 'details' => ['plan' => 'Basic', 'disk_gb' => 20]])->assertSessionHasNoErrors();
    expect(ClientEvent::query()->where('type', ClientEventType::ServiceChanged->value)->count())->toBe($before);

    $this->patch("/services/{$hosting->id}", ['name' => 'Hosting – shop', 'details' => ['plan' => 'Pro', 'disk_gb' => 20]])->assertSessionHasNoErrors();
    $event = ClientEvent::query()->where('type', ClientEventType::ServiceChanged->value)->sole();

    expect(array_keys($event->payload['changes']))->toEqualCanonicalizing(['name', 'plan'])
        ->and($event->payload['changes']['plan'])->toBe(['Basic', 'Pro']);
});

test('a service can be assigned, and "my services" lists what is mine', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $tech = User::factory()->create(['role' => Role::Technical]);
    $client = Client::factory()->create();
    $mine = addService($client, ServiceKind::Domain, ['hostname' => 'a.dz']);
    addService($client, ServiceKind::Domain, ['hostname' => 'b.dz']);

    $this->post("/services/{$mine->id}/assign", ['user_id' => $tech->id])->assertSessionHasNoErrors();
    expect($mine->refresh()->assigned_to)->toBe($tech->id)->and(serviceEventTypes())->toContain('service.assigned');

    $this->actingAs($tech)->get('/services?assigned=me')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('services/Index')
        ->has('services', 1)
        ->where('services.0.id', $mine->id));

    $this->actingAs($owner)->get('/services/export')->assertOk();
});

test('scenario 9: searching a package name finds the Android app', function () {
    $this->actingAsRole(Role::Technical);
    $client = Client::factory()->create(['name' => 'Sodacom']);
    $app = addService($client, ServiceKind::AndroidApp, ['name' => 'Sodacom (Android)', 'identifier' => 'com.example.app']);
    addService($client, ServiceKind::Domain, ['hostname' => 'example.dz']);

    $this->getJson('/search?q=com.example.app')
        ->assertJsonCount(1, 'services')
        ->assertJsonPath('services.0.id', $app->id)
        ->assertJsonPath('services.0.url', "/services/{$app->id}");

    $this->get('/services?q=com.example.app')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('services', 1)
        ->where('services.0.id', $app->id));
});

test('the client page lists services; the add form is there for those who may add one', function () {
    $this->actingAsRole(Role::Finance);
    $client = Client::factory()->create();
    Service::query()->create([
        'client_id' => $client->id,
        'service_type_id' => catalogType(ServiceKind::Domain)->id,
        'kind' => ServiceKind::Domain,
        'name' => 'Domain – example.dz',
        'hostname' => 'example.dz',
        'status' => ServiceStatus::Active,
        'managed_by' => 'us',
    ]);

    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('services', 1)
        ->where('facts.liveServicesCount', 1)
        ->where('serviceForm', null));

    $this->actingAsRole(Role::AccountManager);
    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('services', 1)
        ->has('serviceForm.types'));
});

test('runbook notes and files are kept on the service and its timeline is filtered on it', function () {
    $this->actingAsRole(Role::Technical);
    $client = Client::factory()->create();
    $site = addService($client, ServiceKind::Website, ['hostname' => 'example.dz']);
    addService($client, ServiceKind::Domain, ['hostname' => 'other.dz']);

    $this->post("/services/{$site->id}/notes", ['kind' => 'runbook', 'body' => 'Deployed with Forge from main.'])->assertSessionHasNoErrors();

    $this->get("/services/{$site->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('services/Show')
        ->has('runbooks', 1)
        ->has('notes', 0));

    $events = $this->getJson("/clients/{$client->id}/timeline?service={$site->id}")->json('events');

    expect($events)->not->toBeEmpty()
        ->and(collect($events)->pluck('link')->unique()->values()->all())->toBe(["/services/{$site->id}"]);
});
