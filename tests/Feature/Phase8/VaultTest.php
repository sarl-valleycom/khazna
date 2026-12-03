<?php

use App\Enums\ClientEventType;
use App\Enums\CredentialAction;
use App\Enums\EventAudience;
use App\Enums\NotificationType;
use App\Enums\RevealDenial;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Mail\DailyDigest;
use App\Mail\VaultOffboardingReport;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Credential;
use App\Models\CredentialAccessLog;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\Vault\AccessLog;
use App\Support\Vault\VaultCipher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

/** A service of the client, added by whoever is signed in (the owner in these tests). */
function vaultService(Client $client, ServiceKind $kind = ServiceKind::Hosting): Service
{
    $type = ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();

    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => $type->id,
        'status' => 'active',
        'hostname' => 'atlas-travel.dz',
    ])->assertSessionHasNoErrors();

    return Service::query()->latest('id')->firstOrFail();
}

/** Stores a credential through the form, as the signed-in person. */
function vaultStore(Client $client, string $secret, array $overrides = []): Credential
{
    test()->post("/clients/{$client->id}/credentials", [
        'label' => 'cPanel',
        'kind' => 'login',
        'url' => 'https://atlas-travel.dz:2083',
        'username' => 'atlas',
        'owner' => 'us',
        'sensitivity' => 'normal',
        'secret' => $secret,
        ...$overrides,
    ])->assertSessionHasNoErrors();

    return Credential::query()->latest('id')->firstOrFail();
}

/** Two-factor authentication switched on for this person. */
function vaultTwoFactor(User $user): User
{
    $user->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

/** A reveal with the password just confirmed. */
function vaultReveal(Credential $credential, ?string $reason = null): TestResponse
{
    return test()
        ->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->postJson("/credentials/{$credential->id}/reveal", ['reason' => $reason]);
}

test('scenario 1: the owner stores a credential; the database holds only ciphertext and the audit row has no secret', function () {
    $owner = $this->actingAsRole(Role::Owner);
    vaultTwoFactor($owner);
    $client = Client::factory()->create();
    $secret = 'Tr0ub4dor&3-cpanel-atlas';

    $credential = vaultStore($client, $secret);

    $row = (array) DB::table('credentials')->where('id', $credential->id)->first();
    expect(json_encode($row))->not->toContain($secret)
        ->and($row['secret_ciphertext'])->not->toBeNull()
        ->and($row['key_version'])->toBe(1)
        ->and(app(VaultCipher::class)->open($credential->refresh()))->toBe($secret);

    $audit = DB::table('activity_log')->where('subject_type', Credential::class)->where('subject_id', $credential->id)->get();
    expect($audit)->toHaveCount(1)
        ->and(json_encode($audit))->not->toContain($secret)->not->toContain('secret_ciphertext')
        ->and(json_decode((string) $audit[0]->properties, true)['attributes']['label'])->toBe('cPanel');

    // Nothing serializes it either.
    expect($credential->toArray())->not->toHaveKey('secret_ciphertext');

    $event = ClientEvent::query()->where('type', ClientEventType::CredentialAdded->value)->sole();
    expect($event->audience)->toBe(EventAudience::Vault)
        ->and($event->summary)->toBe('Credential added: cPanel (Login)');

    expect(CredentialAccessLog::query()->sole()->action)->toBe(CredentialAction::Created);
});

test('scenario 2: without 2FA a technician is sent to set it up, then asked for the password, then sees the value; one reveal is logged', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $credential = vaultStore($client, 'sftp-P@ss-2026');

    $tech = User::factory()->create(['role' => Role::Technical, 'vault_access' => true]);
    $this->actingAs($tech);

    // 1. No two-factor authentication: refused, with where to set it up.
    $this->postJson("/credentials/{$credential->id}/reveal")
        ->assertForbidden()
        ->assertJson(['code' => 'two_factor', 'link' => '/settings/security'])
        ->assertJsonMissingPath('value');

    // 2. With 2FA but no recent password: asked to confirm it (423).
    vaultTwoFactor($tech);
    $this->postJson("/credentials/{$credential->id}/reveal")->assertStatus(423)->assertJson(['code' => 'password']);

    // A confirmation older than 15 minutes does not count.
    $this->withSession(['auth.password_confirmed_at' => now()->subMinutes(16)->unix()])
        ->postJson("/credentials/{$credential->id}/reveal")
        ->assertStatus(423);

    // 3. Password confirmed: the value, never cached.
    $response = vaultReveal($credential)->assertOk()->assertJson(['value' => 'sftp-P@ss-2026', 'showSeconds' => 30]);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    $reveals = CredentialAccessLog::query()->where('action', CredentialAction::Revealed->value)->get();
    expect($reveals)->toHaveCount(1)
        ->and($reveals[0]->user_id)->toBe($tech->id)
        ->and($reveals[0]->ip)->toBe('127.0.0.1');

    // The refusals are logged too, each with why.
    expect(CredentialAccessLog::query()->where('action', CredentialAction::Denied->value)->orderBy('id')->get()->map->denial->all())
        ->toBe([RevealDenial::TwoFactor, RevealDenial::Password, RevealDenial::Password]);

    // A reveal is not a timeline event.
    expect(ClientEvent::query()->where('client_id', $client->id)->pluck('type')->all())->toBe([ClientEventType::CredentialAdded]);
});

test('scenario 3: someone without vault access sees "3 credentials (no access)" and nothing else', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $service = vaultService($client);

    foreach (['cPanel', 'WordPress admin', 'SFTP'] as $label) {
        vaultStore($client, "secret-of-{$label}", ['label' => $label, 'service_id' => $service->id]);
    }

    $tech = User::factory()->withTwoFactor()->create(['role' => Role::Technical]);
    $this->actingAs($tech);

    $page = $this->get("/services/{$service->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('services/Show')
        ->where('vault.canUse', false)
        ->where('vault.count', 3)
        ->where('vault.credentials', null)
        ->where('vault.services', []));

    expect($page->getContent())->not->toContain('WordPress admin')->not->toContain('secret-of');

    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('vault.count', 3)
        ->where('vault.credentials', null));

    // Nor can they add, edit or reveal one.
    $credential = Credential::query()->firstOrFail();
    $this->post("/clients/{$client->id}/credentials", ['label' => 'x', 'kind' => 'login', 'owner' => 'us', 'sensitivity' => 'normal', 'secret' => 'x'])->assertForbidden();
    $this->patch("/credentials/{$credential->id}", ['label' => 'x', 'kind' => 'login', 'owner' => 'us', 'sensitivity' => 'normal'])->assertForbidden();
    vaultReveal($credential)->assertForbidden()->assertJson(['code' => 'no_access']);
    expect(CredentialAccessLog::query()->where('user_id', $tech->id)->sole()->denial)->toBe(RevealDenial::NoAccess);

    // Their timeline does not show the vault events.
    $timeline = $this->getJson("/clients/{$client->id}/timeline")->assertOk()->json();
    expect(json_encode($timeline))->not->toContain('Credential added');

    // Given vault access, the same person sees the list.
    $tech->update(['vault_access' => true]);
    $this->get("/services/{$service->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('vault.canUse', true)
        ->has('vault.credentials', 3)
        ->where('vault.credentials.0.label', 'cPanel'));
    expect(json_encode($this->getJson("/clients/{$client->id}/timeline")->json()))->toContain('Credential added');
});

test('scenario 4: the 31st reveal within an hour is refused with 429 and logged as denied', function () {
    $owner = $this->actingAsRole(Role::Owner);
    vaultTwoFactor($owner);
    $credential = vaultStore(Client::factory()->create(), 'rate-limited-secret');

    // 30 reveals in the last hour, the oldest 59 minutes ago.
    foreach (range(1, 30) as $i) {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 09:01:00', 'Africa/Algiers')->addSeconds($i));
        AccessLog::write($credential, $owner, CredentialAction::Revealed);
    }

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'Africa/Algiers'));

    vaultReveal($credential)->assertStatus(429)->assertJson(['code' => 'rate_limit'])->assertJsonMissingPath('value');

    $denied = CredentialAccessLog::query()->where('action', CredentialAction::Denied->value)->sole();
    expect($denied->denial)->toBe(RevealDenial::RateLimit)
        ->and(CredentialAccessLog::query()->where('action', CredentialAction::Revealed->value)->count())->toBe(30);

    // Two minutes later the oldest have left the hour.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:02:00', 'Africa/Algiers'));
    vaultReveal($credential)->assertOk()->assertJson(['value' => 'rate-limited-secret']);
});

test('scenario 5: deactivating a user who revealed 5 credentials sends the owner a report listing those 5', function () {
    Mail::fake();
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create(['name' => 'Atlas Travel']);
    $tech = User::factory()->withTwoFactor()->create(['role' => Role::Technical, 'vault_access' => true, 'name' => 'Karim']);

    $credentials = collect(range(1, 6))->map(fn (int $i): Credential => vaultStore($client, "secret-{$i}", ['label' => "Panel {$i}"]));

    // Five revealed (one of them twice), the sixth never; one revealed 13 months ago does not count.
    $this->actingAs($tech);
    foreach ($credentials->take(5) as $credential) {
        vaultReveal($credential)->assertOk();
    }
    vaultReveal($credentials[0])->assertOk();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2025-11-01 10:00:00', 'Africa/Algiers'));
    AccessLog::write($credentials[5], $tech, CredentialAction::Revealed);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'Africa/Algiers'));

    // The owner already changed one of them after the reveal.
    $this->actingAs($owner);
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:05:00', 'Africa/Algiers'));
    $this->put("/credentials/{$credentials[1]->id}/secret", ['secret' => 'rotated'])->assertSessionHasNoErrors();

    $this->patch("/users/{$tech->id}", [
        'name' => $tech->name,
        'email' => $tech->email,
        'role' => 'technical',
        'office_id' => null,
        'active' => false,
    ])->assertSessionHasNoErrors();

    Mail::assertSent(VaultOffboardingReport::class, function (VaultOffboardingReport $mail) use ($owner): bool {
        $html = $mail->render();

        return $mail->hasTo($owner->email)
            && count($mail->rows) === 5
            && collect($mail->rows)->pluck('label')->all() === ['Panel 1', 'Panel 2', 'Panel 3', 'Panel 4', 'Panel 5']
            && str_contains($html, 'Panel 5')
            && ! str_contains($html, 'Panel 6')
            && ! str_contains($html, 'secret-');
    });
    Mail::assertSentCount(1);

    $notification = $owner->notifications()->where('type', NotificationType::VaultOffboarding->value)->sole();
    expect($notification->data['title'])->toBe('Karim lost vault access: 5 secrets to change')
        ->and($notification->data['url'])->toBe("/vault/offboarding/{$tech->id}");

    $this->get("/vault/offboarding/{$tech->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('vault/Offboarding')
        ->where('person.hasAccess', false)
        ->has('rows', 5)
        ->where('rows.0.label', 'Panel 1')
        ->where('rows.0.reveals', 2)
        ->where('rows.0.done', false)
        ->where('rows.1.done', true));

    // Saving the user again sends nothing more.
    $this->patch("/users/{$tech->id}", ['name' => 'Karim B.', 'email' => $tech->email, 'role' => 'technical', 'office_id' => null, 'active' => false]);
    Mail::assertSentCount(1);
});

test('scenario 6: after vault:rotate-key every credential opens with the new key, and a restored backup decrypts', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $credentials = collect(range(1, 3))->map(fn (int $i): Credential => vaultStore($client, "before-rotation-{$i}", ['label' => "Panel {$i}"]));
    $credentials[2]->delete();

    $oldKey = (string) config('vault.key');
    $newKey = VaultCipher::generateKey();
    Config::set(['vault.key' => $newKey, 'vault.version' => 2, 'vault.previous' => "1:{$oldKey}"]);

    $this->artisan('vault:rotate-key')
        ->expectsOutputToContain('Re-encrypted: 3. Rows still on old versions: 0.')
        ->assertSuccessful();

    // Resumable: a second run finds nothing to do.
    $this->artisan('vault:rotate-key')->expectsOutputToContain('Re-encrypted: 0. Rows still on old versions: 0.')->assertSuccessful();

    // The old key can go: everything opens with the new one alone, removed rows included.
    Config::set(['vault.previous' => '']);
    $cipher = app(VaultCipher::class);
    foreach (Credential::withTrashed()->orderBy('id')->get() as $i => $credential) {
        expect($credential->key_version)->toBe(2)
            ->and($cipher->open($credential))->toBe('before-rotation-'.($i + 1));
    }

    $this->artisan('vault:verify')->expectsOutputToContain('Decrypted: 3. Failed: 0.')->assertSuccessful();

    // The monthly restore test: the backup restored into a scratch database decrypts.
    Config::set('database.connections.vault_restore', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    Schema::connection('vault_restore')->create('credentials', function ($table) {
        $table->id();
        $table->unsignedBigInteger('client_id');
        $table->unsignedBigInteger('service_id')->nullable();
        $table->string('label');
        $table->string('kind');
        $table->string('url')->nullable();
        $table->string('username')->nullable();
        $table->text('secret_ciphertext')->nullable();
        $table->unsignedSmallInteger('key_version')->nullable();
        $table->string('owner');
        $table->string('sensitivity');
        $table->unsignedSmallInteger('rotate_every_days')->nullable();
        $table->timestamp('rotated_at')->nullable();
        $table->date('expires_on')->nullable();
        $table->unsignedBigInteger('created_by')->nullable();
        $table->unsignedBigInteger('updated_by')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    foreach (DB::table('credentials')->get() as $row) {
        DB::connection('vault_restore')->table('credentials')->insert((array) $row);
    }

    $this->artisan('vault:verify', ['--connection' => 'vault_restore'])
        ->expectsOutputToContain('Decrypted: 3. Failed: 0.')
        ->assertSuccessful();

    // Without the right key, nothing opens: that is the point of the offline copy.
    Config::set(['vault.key' => VaultCipher::generateKey()]);
    $this->artisan('vault:verify', ['--connection' => 'vault_restore'])
        ->expectsOutputToContain('Decrypted: 0. Failed: 3.')
        ->assertFailed();
});

test('rotate-key stops short and keeps the old key when a row cannot be read', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $credential = vaultStore($client, 'one');
    vaultStore($client, 'two', ['label' => 'Other']);

    Config::set(['vault.key' => VaultCipher::generateKey(), 'vault.version' => 2, 'vault.previous' => '1:'.config('vault.key')]);
    // A row written with a version this server has no key for.
    DB::table('credentials')->where('id', $credential->id)->update(['key_version' => 7]);

    $this->artisan('vault:rotate-key')
        ->expectsOutputToContain('Re-encrypted: 1. Rows still on old versions: 1.')
        ->expectsOutputToContain("#{$credential->id}: No key for version 7")
        ->assertFailed();
});

test('scenario 7: the client page, the timeline, the digest and every export contain no secret', function () {
    Mail::fake();
    $owner = $this->actingAsRole(Role::Owner);
    vaultTwoFactor($owner);
    $client = Client::factory()->create(['name' => 'Atlas Travel']);
    $service = vaultService($client);
    $secret = 'Known-Test-Secret-7f3a9c';
    $rotated = 'Rotated-Test-Secret-c9a3f7';

    $credential = vaultStore($client, $secret, ['service_id' => $service->id, 'rotate_every_days' => 1]);
    $this->put("/credentials/{$credential->id}/secret", ['secret' => $rotated])->assertSessionHasNoErrors();
    vaultReveal($credential, 'checking the site')->assertOk()->assertJson(['value' => $rotated]);

    // A day later its rotation is due: the bell and the digest speak of it.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 07:30:00', 'Africa/Algiers'));
    $this->artisan('vault:rotation-due')->assertSuccessful();
    $this->artisan('notifications:digest')->assertSuccessful();

    $leaks = fn (string $text): bool => str_contains($text, $secret) || str_contains($text, $rotated);

    expect($leaks($this->get("/clients/{$client->id}")->getContent()))->toBeFalse()
        ->and($leaks($this->get("/services/{$service->id}")->getContent()))->toBeFalse()
        ->and($leaks($this->get('/')->getContent()))->toBeFalse()
        ->and($leaks((string) json_encode($this->getJson("/clients/{$client->id}/timeline")->json())))->toBeFalse()
        ->and($leaks((string) json_encode($this->getJson('/notifications')->json())))->toBeFalse()
        ->and($leaks($this->get('/vault/access-log')->getContent()))->toBeFalse();

    Mail::assertSent(DailyDigest::class, fn ($mail): bool => str_contains($mail->render(), 'Change the secret of cPanel') && ! $leaks($mail->render()));

    foreach (['/clients/export', '/services/export', '/contracts/export', '/dues/export'] as $url) {
        $response = $this->get($url)->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        expect($leaks((string) json_encode($sheet->toArray())))->toBeFalse();
    }
});
