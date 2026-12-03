<?php

use App\Enums\CredentialAction;
use App\Enums\NotificationType;
use App\Enums\RevealDenial;
use App\Enums\Role;
use App\Mail\VaultOffboardingReport;
use App\Models\Client;
use App\Models\Credential;
use App\Models\CredentialAccessLog;
use App\Models\User;
use App\Support\Vault\AccessLog;
use App\Support\Vault\OffboardingReport;
use App\Support\Vault\VaultCipher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

/** Signs in a person who may reveal: vault access, 2FA, password just confirmed. */
function vaultFixRevealer(User $user): User
{
    $user->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_confirmed_at' => now(),
    ])->save();
    test()->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->unix()]);

    return $user;
}

function vaultFixStore(Client $client, array $attributes = []): Credential
{
    test()->post("/clients/{$client->id}/credentials", [
        'label' => 'cPanel',
        'kind' => 'login',
        'owner' => 'us',
        'sensitivity' => 'normal',
        'secret' => 'review-fix-secret',
        ...$attributes,
    ])->assertSessionHasNoErrors();

    return Credential::query()->latest('id')->firstOrFail();
}

test('offboarding lists the secrets the person typed in, and a change they made themselves is not done', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $changedByThem = vaultFixStore($client, ['label' => 'A changed by them']);
    $changedByOwner = vaultFixStore($client, ['label' => 'B changed by the owner']);

    $tech = vaultFixRevealer(User::factory()->create(['role' => Role::Technical, 'vault_access' => true]));
    $this->postJson("/credentials/{$changedByThem->id}/reveal")->assertOk();
    $this->postJson("/credentials/{$changedByOwner->id}/reveal")->assertOk();
    $this->put("/credentials/{$changedByThem->id}/secret", ['secret' => 'one-they-chose'])->assertSessionHasNoErrors();
    $typedByThem = vaultFixStore($client, ['label' => 'C added by them']);

    $this->actingAs($owner)->put("/credentials/{$changedByOwner->id}/secret", ['secret' => 'one-they-never-saw'])->assertSessionHasNoErrors();

    $rows = collect(OffboardingReport::for($tech))->keyBy('label');

    expect($rows->keys()->sort()->values()->all())->toBe(['A changed by them', 'B changed by the owner', 'C added by them'])
        ->and($rows['A changed by them'])->toMatchArray(['reveals' => 1, 'typed' => 1, 'done' => false])
        ->and($rows['B changed by the owner'])->toMatchArray(['reveals' => 1, 'typed' => 0, 'done' => true])
        ->and($rows['C added by them'])->toMatchArray(['id' => $typedByThem->id, 'reveals' => 0, 'typed' => 1, 'done' => false]);

    // Someone else changing it afterwards settles it.
    $this->put("/credentials/{$changedByThem->id}/secret", ['secret' => 'owner-again'])->assertSessionHasNoErrors();
    expect(collect(OffboardingReport::for($tech))->firstWhere('label', 'A changed by them')['done'])->toBeTrue();
});

test('a person who only added secrets is reported when they lose access', function () {
    Mail::fake();
    $owner = $this->actingAsRole(Role::Owner);
    $tech = User::factory()->create(['role' => Role::Technical, 'vault_access' => true]);

    $this->actingAs($tech);
    vaultFixStore(Client::factory()->create(), ['label' => 'Typed by the tech']);

    $this->actingAs($owner)->patch("/users/{$tech->id}", [
        'name' => $tech->name, 'email' => $tech->email, 'role' => 'technical', 'office_id' => null, 'active' => false,
    ])->assertSessionHasNoErrors();

    Mail::assertSent(VaultOffboardingReport::class, fn (VaultOffboardingReport $mail): bool => $mail->rows[0]['label'] === 'Typed by the tech');
});

test('a mail server that fails does not undo the deactivation nor hide the report', function () {
    Exceptions::fake();
    $owner = $this->actingAsRole(Role::Owner);
    User::factory()->create(['role' => Role::Owner]);
    $tech = User::factory()->create(['role' => Role::Technical, 'vault_access' => true]);
    AccessLog::write(vaultFixStore(Client::factory()->create()), $tech, CredentialAction::Revealed);

    Mail::shouldReceive('to')->twice()->andThrow(new RuntimeException('SMTP unreachable'));

    $this->patch("/users/{$tech->id}", [
        'name' => $tech->name, 'email' => $tech->email, 'role' => 'technical', 'office_id' => null, 'active' => false,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($tech->refresh()->active)->toBeFalse()
        ->and(DB::table('notifications')->where('type', NotificationType::VaultOffboarding->value)->count())->toBe(2);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'SMTP unreachable');
});

test('a client is not deleted while the vault holds its credentials, and a deleted client\'s credentials are not revealed', function () {
    vaultFixRevealer($this->actingAsRole(Role::Owner));
    $client = Client::factory()->create();
    $credential = vaultFixStore($client);

    $this->delete("/clients/{$client->id}")->assertSessionHas('error', 'This client still has credentials in the vault. Hand them over or remove them first.');
    expect($client->refresh()->trashed())->toBeFalse();

    // A client deleted before this rule: its credentials stay sealed.
    DB::table('clients')->where('id', $client->id)->update(['deleted_at' => now()]);
    $this->postJson("/credentials/{$credential->id}/reveal")->assertForbidden()->assertJson(['code' => RevealDenial::NoAccess->value]);
    expect(CredentialAccessLog::query()->latest('id')->firstOrFail()->denial)->toBe(RevealDenial::NoAccess);

    // Removed first, the client can go.
    DB::table('clients')->where('id', $client->id)->update(['deleted_at' => null]);
    $this->delete("/credentials/{$credential->id}")->assertSessionHasNoErrors();
    $this->delete("/clients/{$client->id}")->assertRedirect('/clients');
    expect($client->refresh()->trashed())->toBeTrue();
});

test('the longest secret the form accepts, in multibyte characters, is stored and revealed', function () {
    vaultFixRevealer($this->actingAsRole(Role::Owner));
    $note = str_repeat('—', 16000);

    $credential = vaultFixStore(Client::factory()->create(), ['kind' => 'secure_note', 'secret' => $note]);
    expect(app(VaultCipher::class)->open($credential))->toBe($note);

    $this->put("/credentials/{$credential->id}/secret", ['secret' => str_repeat('€', 16000)])->assertSessionHasNoErrors();
    $this->postJson("/credentials/{$credential->id}/reveal")->assertOk()->assertJson(['value' => str_repeat('€', 16000)]);
});

test('the access log honours the rows per page the table asks for', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $credential = vaultFixStore(Client::factory()->create());
    foreach (range(1, 11) as $ignored) {
        AccessLog::write($credential, $owner, CredentialAction::Revealed);
    }

    $page = fn (string $query) => $this->get('/vault/access-log'.$query)->assertOk()->viewData('page')['props'];

    expect(count($page('')['rows']))->toBe(10)
        ->and($page('')['perPage'])->toBe(10)
        ->and(count($page('?per_page=25')['rows']))->toBe(12)
        ->and($page('?per_page=25')['perPage'])->toBe(25)
        ->and($page('?per_page=7')['perPage'])->toBe(10);
});

test('Today lists the most overdue secrets first', function () {
    $this->actingAsRole(Role::Owner);
    $clients = Client::factory()->count(3)->create();

    // Eleven due a little, on the first clients; the most overdue on the last client.
    foreach (range(1, 11) as $i) {
        vaultFixStore($clients[$i % 2], ['label' => "Due {$i}", 'rotate_every_days' => 30]);
    }
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 10:00:00', 'Africa/Algiers'));
    vaultFixStore($clients[2], ['label' => 'Long overdue', 'rotate_every_days' => 30]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 10:00:00', 'Africa/Algiers'));
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('sections.rotations.count', 12)
        ->has('sections.rotations.rows', 10)
        ->where('sections.rotations.rows.0.label', 'Long overdue')
        ->where('sections.rotations.rows.0.dueOn', '2026-07-01'));
});
