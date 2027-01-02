<?php

use App\Enums\Capability;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Office;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

/*
 * The whole role × capability matrix in one place. A change here is a change of who may do
 * what: it must be deliberate, so this test fails until the expected list is updated too.
 */
test('each role has exactly its capabilities', function (Role $role, array $expected) {
    $actual = array_map(fn (Capability $capability): string => $capability->value, $role->capabilities());
    sort($actual);
    sort($expected);

    expect($actual)->toBe($expected);
})->with([
    'owner' => [Role::Owner, Capability::values()],
    'finance' => [Role::Finance, [
        'attendance.edit', 'attendance.view', 'billing.manage', 'billing.view', 'clients.import', 'clients.legal',
        'clients.manage', 'clients.view', 'costs.manage', 'money.view', 'notes.manage', 'services.view',
    ]],
    'account manager' => [Role::AccountManager, ['billing.view', 'clients.manage', 'clients.view', 'notes.manage', 'services.create', 'services.view']],
    'technical' => [Role::Technical, ['clients.view', 'notes.manage', 'services.create', 'services.manage', 'services.view']],
]);

test('every capability reaches the pages through the shared abilities', function () {
    $this->actingAsRole(Role::Technical);

    $this->get('/clients')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('auth.user.abilities', function ($abilities) {
            $abilities = collect($abilities);

            return collect(Capability::values())->every(fn (string $key) => $abilities->has($key))
                && $abilities->get('clients.view') === true
                && $abilities->get('billing.view') === false;
        }));
});

test('a technical user sees clients but no amount, contract, due, payment or account', function () {
    $office = Office::factory()->create();
    $client = Client::factory()->create();
    $contract = Contract::factory()->create(['client_id' => $client->id]);
    $due = Due::factory()->forClient($client)->create(['contract_id' => $contract->id]);
    $account = Account::factory()->forOffice($office)->create();
    $payment = Payment::factory()->create(['due_id' => $due->id, 'account_id' => $account->id]);

    $this->actingAsRole(Role::Technical);

    $this->get('/clients')->assertOk();
    $this->get("/clients/{$client->id}")->assertOk();
    // The dues triage is about money; a technician starts from Today instead.
    $this->get('/')->assertOk();
    $this->get('/dues')->assertRedirect('/');

    foreach ([
        '/dashboard', '/contracts', "/contracts/{$contract->id}", '/dues/export',
        "/clients/{$client->id}/statement", '/accounts', "/accounts/{$account->id}",
        '/forecast', '/reports/cash', '/suppliers', '/categories', '/employees',
        '/users', '/offices', '/settings', '/audit-log', '/contracts/current-periods',
        "/payments/{$payment->id}/receipt", '/clients/import',
    ] as $uri) {
        $this->get($uri)->assertForbidden();
    }

    // Valid payloads, so the request reaches authorization instead of stopping at validation.
    $this->post("/dues/{$due->id}/payments", [
        'amount_cents' => 1000, 'account_id' => $account->id, 'method' => 'cash', 'paid_on' => now()->toDateString(),
    ])->assertForbidden();
    $this->post('/clients', ['name' => 'New client', 'phone' => '0550123456'])->assertForbidden();
    $this->patch("/clients/{$client->id}", ['name' => 'Renamed', 'phone' => '0550123456'])->assertForbidden();
    $this->delete("/clients/{$client->id}")->assertForbidden();
});

test('a technical user\'s client page carries no money at all', function () {
    $client = Client::factory()->create();
    $contract = Contract::factory()->create(['client_id' => $client->id, 'amount_cents' => 1_234_500]);
    Due::factory()->forClient($client)->create(['contract_id' => $contract->id, 'amount_due_cents' => 1_234_500]);

    $this->actingAsRole(Role::Technical);

    $response = $this->get("/clients/{$client->id}")->assertOk();

    expect($response->getContent())
        ->not->toContain('1234500')
        ->not->toContain('12,345.00');
});
