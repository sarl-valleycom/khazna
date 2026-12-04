<?php

use App\Data\CredentialData;
use App\Enums\CredentialAction;
use App\Enums\RevealDenial;
use App\Enums\Role;
use App\Models\Client;
use App\Models\Credential;
use App\Models\CredentialAccessLog;
use App\Models\User;
use App\Support\Vault\RevealFailed;
use App\Support\Vault\VaultCipher;
use App\Support\Vault\VaultException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'Africa/Algiers'));
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

/** The owner, with two-factor authentication and a password confirmed just now. */
function safetyOwner(): User
{
    $owner = test()->actingAsRole(Role::Owner);
    $owner->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    test()->withSession(['auth.password_confirmed_at' => now()->unix()]);

    return $owner;
}

/** Every row of every table, as one string. */
function safetyDatabaseDump(): string
{
    $dump = '';

    foreach (DB::select('SHOW TABLES') as $table) {
        $name = (string) array_values((array) $table)[0];
        $dump .= $name.':'.json_encode(DB::table($name)->get())."\n";
    }

    return $dump;
}

test('VLT-17: a known secret is nowhere in the database or the application log', function () {
    Mail::fake();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message.' '.json_encode($message->context);
    });

    safetyOwner();
    $client = Client::factory()->create();
    $first = 'First-Known-Secret-91b2';
    $second = 'Second-Known-Secret-2b19';

    $this->post("/clients/{$client->id}/credentials", [
        'label' => 'Store console', 'kind' => 'api_key', 'owner' => 'client', 'sensitivity' => 'high',
        'rotate_every_days' => 1, 'secret' => $first,
    ])->assertSessionHasNoErrors();
    $credential = Credential::query()->sole();

    $this->postJson("/credentials/{$credential->id}/reveal", ['reason' => 'debugging the payment hook'])->assertOk()->assertJson(['value' => $first]);
    $this->put("/credentials/{$credential->id}/secret", ['secret' => $second])->assertSessionHasNoErrors();
    $this->patch("/credentials/{$credential->id}", [
        'label' => 'Store console (prod)', 'kind' => 'api_key', 'owner' => 'client', 'sensitivity' => 'high', 'rotate_every_days' => 1,
    ])->assertSessionHasNoErrors();

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 07:30:00', 'Africa/Algiers'));
    $this->artisan('vault:rotation-due')->assertSuccessful();
    $this->artisan('notifications:digest')->assertSuccessful();
    $this->delete("/credentials/{$credential->id}", ['handover' => true])->assertSessionHasNoErrors();

    $dump = safetyDatabaseDump();
    expect($dump)->toContain('Store console (prod)')
        ->and($dump)->not->toContain($first)
        ->and($dump)->not->toContain($second)
        ->and(implode("\n", $logged))->not->toContain($first)
        ->and(implode("\n", $logged))->not->toContain($second);
});

test('a secret typed into a form that fails validation is not kept in the session', function () {
    safetyOwner();
    $client = Client::factory()->create();

    $this->post("/clients/{$client->id}/credentials", ['kind' => 'login', 'owner' => 'us', 'sensitivity' => 'normal', 'secret' => 'Typed-But-Not-Saved-77'])
        ->assertSessionHasErrors('label');

    expect(json_encode(session()->all()))->not->toContain('Typed-But-Not-Saved-77')
        ->and(session()->getOldInput('secret'))->toBeNull();
});

test('VLT-06, VLT-07: editing never takes a secret, and nothing describing a credential has one', function () {
    safetyOwner();
    $credential = Credential::factory()->secret('Original-Secret-11')->create();

    $this->patch("/credentials/{$credential->id}", [
        'label' => 'Renamed', 'kind' => 'login', 'owner' => 'us', 'sensitivity' => 'normal', 'secret' => 'Sneaky-New-Secret',
    ])->assertSessionHasErrors('secret');

    expect(app(VaultCipher::class)->open($credential->refresh()))->toBe('Original-Secret-11')
        ->and($credential->label)->not->toBe('Renamed');

    $properties = array_map(fn (ReflectionProperty $property): string => $property->getName(), (new ReflectionClass(CredentialData::class))->getProperties());
    expect(array_filter($properties, fn (string $name): bool => stripos($name, 'secret') !== false || stripos($name, 'cipher') !== false))->toBe([])
        ->and(in_array('secret_ciphertext', (new Credential)->getFillable(), true))->toBeFalse()
        ->and($credential->toArray())->not->toHaveKey('secret_ciphertext');

    // "Change secret" is its own action: it restarts the rotation and says so on the timeline.
    $this->put("/credentials/{$credential->id}/secret", ['secret' => 'Brand-New-22'])->assertSessionHasNoErrors();
    $credential->refresh();
    expect(app(VaultCipher::class)->open($credential))->toBe('Brand-New-22')
        ->and($credential->rotated_at?->toIso8601String())->toBe(now()->utc()->toIso8601String())
        ->and($credential->client()->firstOrFail()->events()->where('type', 'credential.rotated')->sole()->summary)->toStartWith('Secret changed: ');
});

test('VLT-18: a ciphertext copied onto another credential row fails to decrypt', function () {
    safetyOwner();
    $client = Client::factory()->create();
    $a = Credential::factory()->for($client)->secret('Secret-Of-A')->create();
    $b = Credential::factory()->for($client)->secret('Secret-Of-B')->create();

    DB::table('credentials')->where('id', $b->id)->update(['secret_ciphertext' => $a->secret_ciphertext]);
    $b->refresh();

    expect(fn () => app(VaultCipher::class)->open($b))->toThrow(VaultException::class, "Credential {$b->id} holds a ciphertext made for another row.");

    Exceptions::fake();
    $response = $this->postJson("/credentials/{$b->id}/reveal")->assertStatus(500)->assertJson(['code' => 'error']);
    expect($response->getContent())->not->toContain('Secret-Of-A');
    expect(CredentialAccessLog::query()->where('credential_id', $b->id)->where('action', CredentialAction::Denied->value)->sole()->denial)->toBe(RevealDenial::Error);
    Exceptions::assertReported(RevealFailed::class);

    // A ciphertext tampered with does not open either.
    DB::table('credentials')->where('id', $a->id)->update(['secret_ciphertext' => base64_encode('{"iv":"x","value":"y","mac":"","tag":"z"}')]);
    expect(fn () => app(VaultCipher::class)->open($a->refresh()))->toThrow(VaultException::class);
});

test('VLT-19: a high sensitivity credential needs a reason, which goes into the log', function () {
    $owner = safetyOwner();
    $credential = Credential::factory()->high()->secret('High-Value')->create();

    $this->postJson("/credentials/{$credential->id}/reveal")->assertStatus(422)->assertJson(['code' => 'reason'])->assertJsonValidationErrors('reason');
    $this->postJson("/credentials/{$credential->id}/reveal", ['reason' => 'renewing the SSL at the host'])->assertOk()->assertJson(['value' => 'High-Value']);

    $rows = CredentialAccessLog::query()->where('credential_id', $credential->id)->orderBy('id')->get();
    expect($rows->map(fn (CredentialAccessLog $row): array => [$row->action, $row->denial, $row->reason])->all())->toBe([
        [CredentialAction::Denied, RevealDenial::Reason, null],
        [CredentialAction::Revealed, null, 'renewing the SSL at the host'],
    ])->and($rows[1]->user_id)->toBe($owner->id);
});

test('VLT-20: an exception during a reveal is reported without the decrypted value or the request body', function () {
    safetyOwner();
    $credential = Credential::factory()->secret('Decrypted-Value-55')->create();
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message->message.' '.json_encode($message->context);
    });

    // Something fails after the secret was decrypted, with an exception that would leak both.
    CredentialAccessLog::creating(function (CredentialAccessLog $row): void {
        if ($row->action === CredentialAction::Revealed) {
            throw new RuntimeException('insert failed: value=Decrypted-Value-55 reason=Body-Reason-Text');
        }
    });

    Exceptions::fake();

    $response = $this->postJson("/credentials/{$credential->id}/reveal", ['reason' => 'Body-Reason-Text'])
        ->assertStatus(500)
        ->assertJson(['code' => 'error']);
    expect($response->getContent())->not->toContain('Decrypted-Value-55');

    Exceptions::assertReported(function (RevealFailed $exception) use ($credential): bool {
        $text = $exception->getMessage().$exception->getTraceAsString();

        return $exception->getPrevious() === null
            && $exception->getMessage() === "Revealing credential {$credential->id} failed (RuntimeException)."
            && ! str_contains($text, 'Decrypted-Value-55')
            && ! str_contains($text, 'Body-Reason-Text');
    });
    Exceptions::assertNotReported(RuntimeException::class);

    // The refusal is logged; the reveal is not.
    expect(CredentialAccessLog::query()->where('credential_id', $credential->id)->sole()->denial)->toBe(RevealDenial::Error)
        ->and(implode("\n", $logged))->not->toContain('Decrypted-Value-55');
});

test('VLT-01: without a vault key, the vault says so and the rest of Khazna works', function () {
    safetyOwner();
    $client = Client::factory()->create();
    $credential = Credential::factory()->for($client)->create();

    Config::set('vault.key', null);

    $this->get("/clients/{$client->id}")->assertOk()->assertInertia(fn ($page) => $page
        ->where('vault.configured', false)
        ->has('vault.credentials', 1));

    $this->post("/clients/{$client->id}/credentials", ['label' => 'x', 'kind' => 'login', 'owner' => 'us', 'sensitivity' => 'normal', 'secret' => 'x'])
        ->assertSessionHasErrors(['secret' => 'The vault is not configured on this server: set VAULT_KEY first.']);

    $this->postJson("/credentials/{$credential->id}/reveal")->assertStatus(503)->assertJson(['code' => 'not_configured']);
    expect(CredentialAccessLog::query()->sole()->denial)->toBe(RevealDenial::NotConfigured);

    // A key of the wrong length is not a key.
    Config::set('vault.key', base64_encode('too short'));
    expect(app(VaultCipher::class)->configured())->toBeFalse();

    $this->artisan('vault:rotate-key')->expectsOutputToContain('The vault is not configured')->assertFailed();
});

test('the access log is append-only', function () {
    safetyOwner();
    $credential = Credential::factory()->create();
    $this->postJson("/credentials/{$credential->id}/reveal")->assertOk();
    $row = CredentialAccessLog::query()->sole();

    expect(fn () => $row->update(['reason' => 'edited']))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class)
        ->and(fn () => $credential->forceDelete())->toThrow(LogicException::class);
});

test('the reveal dialog\'s path: refused for the password, confirmed through Fortify, then revealed', function () {
    $owner = test()->actingAsRole(Role::Owner);
    $owner->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $credential = Credential::factory()->secret('After-Confirmation')->create();

    $this->postJson("/credentials/{$credential->id}/reveal")->assertStatus(423)->assertJson(['code' => 'password']);
    $this->postJson('/user/confirm-password', ['password' => 'wrong'])->assertStatus(422);
    $this->postJson("/credentials/{$credential->id}/reveal")->assertStatus(423);

    $this->postJson('/user/confirm-password', ['password' => 'password'])->assertCreated();
    $this->postJson("/credentials/{$credential->id}/reveal")->assertOk()->assertJson(['value' => 'After-Confirmation']);

    // Fifteen minutes later it asks again, though the rest of Khazna would wait three hours.
    CarbonImmutable::setTestNow(now()->addMinutes(15));
    $this->postJson("/credentials/{$credential->id}/reveal")->assertStatus(423);
});

test('a credential address is a web address: a bare host gets https://, any other scheme is refused', function () {
    safetyOwner();
    $client = Client::factory()->create();
    $fields = ['label' => 'cPanel', 'kind' => 'login', 'owner' => 'us', 'sensitivity' => 'normal', 'secret' => 'Panel-Secret-1'];

    $this->post("/clients/{$client->id}/credentials", [...$fields, 'url' => 'cpanel.example.dz'])->assertSessionHasNoErrors();
    $this->post("/clients/{$client->id}/credentials", [...$fields, 'url' => 'cpanel.example.dz:2083'])->assertSessionHasNoErrors();
    $this->post("/clients/{$client->id}/credentials", [...$fields, 'url' => 'http://192.168.1.10:8080/admin'])->assertSessionHasNoErrors();

    expect(Credential::query()->orderBy('id')->pluck('url')->all())
        ->toBe(['https://cpanel.example.dz', 'https://cpanel.example.dz:2083', 'http://192.168.1.10:8080/admin']);

    foreach (['javascript:alert(document.domain)', 'JavaScript://%0aalert(1)', 'data:text/html,<script>alert(1)</script>', 'ftp://files.example.dz'] as $url) {
        $this->post("/clients/{$client->id}/credentials", [...$fields, 'url' => $url])
            ->assertSessionHasErrors(['url' => 'Enter a web address that starts with http:// or https://, like https://cpanel.example.dz.']);
    }

    // Editing goes through the same rule.
    $credential = Credential::query()->firstOrFail();
    $this->patch("/credentials/{$credential->id}", [...$fields, 'secret' => null, 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');

    expect(Credential::query()->count())->toBe(3)
        ->and($credential->refresh()->url)->toBe('https://cpanel.example.dz');
});

test('the reveal dialog\'s first check says what is missing, and logs and reveals nothing', function () {
    $tech = test()->actingAsRole(Role::Technical, ['vault_access' => true]);
    $credential = Credential::factory()->secret('Checked-Not-Shown')->create();
    $check = fn () => $this->postJson("/credentials/{$credential->id}/reveal", ['check' => true]);

    // No two-factor authentication: said straight away, with where to set it up.
    $check()->assertForbidden()->assertJson(['code' => 'two_factor', 'link' => '/settings/security'])->assertJsonMissingPath('value');

    $tech->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $check()->assertStatus(423)->assertJson(['code' => 'password']);

    $this->withSession(['auth.password_confirmed_at' => now()->unix()]);
    $check()->assertOk()->assertExactJson(['ready' => true]);

    expect(CredentialAccessLog::query()->count())->toBe(0);

    // The reveal itself is logged as before.
    $this->postJson("/credentials/{$credential->id}/reveal")->assertOk()->assertJson(['value' => 'Checked-Not-Shown']);
    expect(CredentialAccessLog::query()->pluck('action')->all())->toBe([CredentialAction::Revealed]);
});
