<?php

use App\Enums\ClientEventType;
use App\Enums\CredentialAction;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Mail\VaultOffboardingReport;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Credential;
use App\Models\CredentialAccessLog;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\Vault\AccessLog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function lifecycleService(Client $client): Service
{
    $type = ServiceType::query()->where('kind', ServiceKind::Hosting->value)->where('active', true)->orderBy('position')->firstOrFail();

    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => $type->id,
        'status' => 'active',
        'hostname' => 'atlas-travel.dz',
    ])->assertSessionHasNoErrors();

    return Service::query()->latest('id')->firstOrFail();
}

function lifecycleCredential(Client $client, array $attributes = []): Credential
{
    test()->post("/clients/{$client->id}/credentials", [
        'label' => 'cPanel',
        'kind' => 'login',
        'owner' => 'us',
        'sensitivity' => 'normal',
        'secret' => 'lifecycle-secret',
        ...$attributes,
    ])->assertSessionHasNoErrors();

    return Credential::query()->latest('id')->firstOrFail();
}

test('VLT-13: a secret due to be changed is announced once to vault users and listed on their Today page', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $vaultTech = User::factory()->create(['role' => Role::Technical, 'vault_access' => true]);
    $tech = User::factory()->create(['role' => Role::Technical]);
    $client = Client::factory()->create(['name' => 'Atlas Travel']);
    $service = lifecycleService($client);

    $due = lifecycleCredential($client, ['label' => 'Registrar', 'rotate_every_days' => 30, 'service_id' => $service->id]);
    lifecycleCredential($client, ['label' => 'Not yet', 'rotate_every_days' => 31]);
    lifecycleCredential($client, ['label' => 'Never']);

    // 30 days later, in the evening: the first is due today, the second tomorrow.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-04 20:00:00', 'Africa/Algiers'));
    $this->artisan('vault:rotation-due')->expectsOutputToContain('Due: 1. Notified: 2.')->assertSuccessful();
    $this->artisan('vault:rotation-due')->expectsOutputToContain('Due: 1. Notified: 0.')->assertSuccessful();

    $notification = $vaultTech->notifications()->where('type', NotificationType::RotationDue->value)->sole();
    expect($notification->data['title'])->toBe('Change the secret of Registrar')
        ->and($notification->data['url'])->toBe("/services/{$service->id}?tab=credentials")
        ->and($owner->notifications()->where('type', NotificationType::RotationDue->value)->count())->toBe(1)
        ->and($tech->notifications()->count())->toBe(0);

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sections.rotations.count', 1)
        ->where('sections.rotations.rows.0.label', 'Registrar')
        ->where('sections.rotations.rows.0.dueOn', '2027-01-04'));

    $this->actingAs($tech)->get('/')->assertInertia(fn (AssertableInertia $page) => $page->missing('sections.rotations'));

    // Changing the secret restarts the period.
    $this->actingAs($owner)->put("/credentials/{$due->id}/secret", ['secret' => 'fresh'])->assertSessionHasNoErrors();
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.rotations.count', 0));
    $this->get("/services/{$service->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('vault.credentials.0.rotationDue', false)
        ->where('vault.credentials.0.rotationDueOn', '2027-02-03'));
});

test('VLT-15: ending a service asks what happens to its credentials; removing them is soft and on the timeline', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $kept = lifecycleService($client);
    $removed = lifecycleService($client);
    lifecycleCredential($client, ['label' => 'Kept panel', 'service_id' => $kept->id]);
    lifecycleCredential($client, ['label' => 'Removed panel', 'service_id' => $removed->id]);
    lifecycleCredential($client, ['label' => 'Removed SFTP', 'service_id' => $removed->id]);

    $this->post("/services/{$kept->id}/status", ['transition' => 'end', 'end_reason' => 'canceled_by_client', 'credentials' => 'keep'])->assertSessionHasNoErrors();
    $this->post("/services/{$removed->id}/status", ['transition' => 'end', 'end_reason' => 'canceled_by_client', 'credentials' => 'remove'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Its 2 credentials were removed.'));

    expect(Credential::query()->pluck('label')->all())->toBe(['Kept panel'])
        ->and(Credential::withTrashed()->count())->toBe(3)
        ->and(ClientEvent::query()->where('type', ClientEventType::CredentialRemoved->value)->pluck('summary')->sort()->values()->all())->toBe([
            'Credential removed: Removed SFTP (Login) on '.$removed->name.': The service ended.',
            'Credential removed: Removed panel (Login) on '.$removed->name.': The service ended.',
        ]);

    // What is kept waits on Today, to be handed over or removed.
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sections.handovers.count', 1)
        ->where('sections.handovers.rows.0.label', 'Kept panel'));

    // VLT-16: the handover is a reveal with the reason "handover", then a removal that says so.
    $this->actingAs(User::query()->where('role', Role::Owner->value)->firstOrFail()->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => now(),
    ]));
    auth()->user()->save();
    $credential = Credential::query()->sole();
    $this->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->postJson("/credentials/{$credential->id}/reveal", ['reason' => 'handover'])
        ->assertOk();
    $this->delete("/credentials/{$credential->id}", ['handover' => true])->assertSessionHasNoErrors();

    expect(CredentialAccessLog::query()->where('credential_id', $credential->id)->where('action', CredentialAction::Revealed->value)->sole()->reason)->toBe('handover')
        ->and(ClientEvent::query()->where('type', ClientEventType::CredentialRemoved->value)->latest('id')->firstOrFail()->summary)->toContain('(handed over to the client)');
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.handovers.count', 0));
});

test('someone without vault access who ends a service leaves its credentials in place', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $service = lifecycleService($client);
    lifecycleCredential($client, ['service_id' => $service->id]);

    $this->actingAs(User::factory()->create(['role' => Role::Technical]));
    $this->post("/services/{$service->id}/status", ['transition' => 'end', 'end_reason' => 'canceled_by_client', 'credentials' => 'remove'])->assertSessionHasNoErrors();

    expect(Credential::query()->count())->toBe(1);

    // The owner sees them waiting, with the handover banner's data.
    $this->actingAs($owner)->get("/services/{$service->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('service.status', 'ended')
        ->has('vault.credentials', 1));
});

test('VLT-12: the access log is for vault.audit and filters by person, credential, client and date', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $atlas = Client::factory()->create(['name' => 'Atlas']);
    $nova = Client::factory()->create(['name' => 'Nova']);
    $a = lifecycleCredential($atlas, ['label' => 'Atlas panel']);
    $n = lifecycleCredential($nova, ['label' => 'Nova panel']);
    $tech = User::factory()->create(['role' => Role::Technical, 'vault_access' => true, 'name' => 'Karim']);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-01 09:00:00', 'Africa/Algiers'));
    AccessLog::write($a, $tech, CredentialAction::Revealed, 'early');
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 09:00:00', 'Africa/Algiers'));
    AccessLog::write($n, $tech, CredentialAction::Revealed, 'later');

    $rows = fn (array $query): array => $this->get('/vault/access-log?'.http_build_query($query))->assertOk()->viewData('page')['props']['rows'];

    expect(count($rows([])))->toBe(4)
        ->and(array_column($rows(['user' => $tech->id]), 'reason'))->toBe(['later', 'early'])
        ->and(array_column($rows(['client' => $atlas->id]), 'credential'))->toBe(['Atlas panel', 'Atlas panel'])
        ->and(array_column($rows(['credential' => $n->id, 'action' => 'revealed']), 'reason'))->toBe(['later'])
        ->and(array_column($rows(['user' => $tech->id, 'from' => '2026-12-02', 'to' => '2026-12-05']), 'reason'))->toBe(['later']);

    // Vault access is not vault audit.
    $this->actingAs($tech)->get('/vault/access-log')->assertForbidden();
    $this->get("/vault/offboarding/{$owner->id}")->assertForbidden();
    $this->actingAs($tech)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('auth.user.abilities', fn ($abilities): bool => $abilities['vault.use'] === true && $abilities['vault.audit'] === false));
});

test('VLT-14: losing the vault flag, not only deactivation, sends the report; the owner grants access in the users admin', function () {
    Mail::fake();
    $owner = $this->actingAsRole(Role::Owner);
    $tech = User::factory()->create(['role' => Role::Technical]);
    $credential = lifecycleCredential(Client::factory()->create());

    $base = ['name' => $tech->name, 'email' => $tech->email, 'role' => 'technical', 'office_id' => null, 'active' => true];

    $this->patch("/users/{$tech->id}", [...$base, 'vault_access' => true])->assertSessionHasNoErrors();
    expect($tech->refresh()->vault_access)->toBeTrue();

    $this->get('/users')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('users', fn ($users): bool => collect($users)->firstWhere('id', $tech->id)['canUseVault'] === true
            && collect($users)->firstWhere('id', $tech->id)['twoFactor'] === false));

    // Granted access but never revealed anything: nothing to report when it goes.
    $this->patch("/users/{$tech->id}", [...$base, 'vault_access' => false])->assertSessionHasNoErrors();
    Mail::assertNothingSent();

    $this->patch("/users/{$tech->id}", [...$base, 'vault_access' => true]);
    AccessLog::write($credential, $tech->refresh(), CredentialAction::Revealed);

    // Leaving out the flag keeps it.
    $this->patch("/users/{$tech->id}", [...$base, 'name' => 'Renamed']);
    expect($tech->refresh()->vault_access)->toBeTrue();
    Mail::assertNothingSent();

    $this->patch("/users/{$tech->id}", [...$base, 'vault_access' => false]);
    Mail::assertSent(VaultOffboardingReport::class, fn (VaultOffboardingReport $mail): bool => $mail->hasTo($owner->email) && count($mail->rows) === 1);

    // Only the owner manages users, so only the owner grants vault access.
    $this->actingAs(User::factory()->create(['role' => Role::Finance]))
        ->patch("/users/{$tech->id}", [...$base, 'vault_access' => true])
        ->assertForbidden();
});
