<?php

use App\Enums\Role;
use App\Models\Account;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Office;
use App\Models\Payment;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function clientCsv(array $headers, array $rows, string $delimiter = ','): string
{
    $handle = fopen('php://temp', 'r+');

    if ($handle === false) {
        throw new RuntimeException('Could not open temporary CSV stream.');
    }

    fputcsv($handle, $headers, $delimiter, '"', '\\');

    foreach ($rows as $row) {
        fputcsv($handle, $row, $delimiter, '"', '\\');
    }

    rewind($handle);
    $contents = stream_get_contents($handle);
    fclose($handle);

    return $contents === false ? '' : $contents;
}

function clientCsvFile(string $contents, string $name = 'clients.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

function importToken(string $location): string
{
    preg_match('/clients\/import\/([A-Za-z0-9]{40})/', $location, $matches);

    return $matches[1] ?? '';
}

test('guests are redirected from the clients pages', function () {
    $client = Client::factory()->create();

    $this->get(route('clients.index'))->assertRedirect(route('login'));
    $this->get(route('clients.show', $client))->assertRedirect(route('login'));
    $this->get(route('clients.import'))->assertRedirect(route('login'));
});

test('every role may open the client list', function (Role $role) {
    $this->actingAsRole($role);

    $this->get(route('clients.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('clients/Index'));
})->with([
    'owner' => [Role::Owner],
    'finance' => [Role::Finance],
    'account manager' => [Role::AccountManager],
]);

test('the owner can create a client and the phone is normalized', function () {
    $this->actingAsRole(Role::Owner);

    $this->post(route('clients.store'), [
        'name' => 'Acme Algeria',
        'contact' => 'Samir',
        'phone' => '0550 12 34 56',
        'email' => 'samir@acme.test',
        'address' => '1 Rue Didouche, Alger',
        'notes' => 'Pays on time.',
    ])->assertStatus(303)->assertRedirect(route('clients.show', Client::query()->latest('id')->value('id')));

    $client = Client::query()->where('name', 'Acme Algeria')->firstOrFail();

    expect($client->phone)->toBe('213550123456')
        ->and($client->contact)->toBe('Samir')
        ->and(Activity::query()->where('subject_type', Client::class)->count())->toBe(1);
});

test('an invalid phone number is refused', function () {
    $this->actingAsRole(Role::Owner);

    $this->post(route('clients.store'), [
        'name' => 'Bad phone',
        'phone' => '0190 12 34 56',
    ])->assertSessionHasErrors(['phone' => 'Enter a valid Algerian phone number, for example 0550 12 34 56 or 021 23 45 67.']);

    expect(Client::query()->count())->toBe(0);
});

test('a client can be saved with a landline as its main phone', function () {
    $this->actingAsRole(Role::Owner);

    $this->post(route('clients.store'), [
        'name' => 'Office line',
        'phone' => '021 23 45 67',
    ])->assertSessionHasNoErrors();

    $client = Client::query()->where('name', 'Office line')->firstOrFail();

    expect($client->phone)->toBe('21321234567');

    $this->get(route('clients.show', $client))
        ->assertInertia(fn (Assert $page) => $page->where('client.phoneDisplay', '021 23 45 67'));
});

test('every role, in any office, creates a client with just a name and a phone', function (Role $role) {
    $this->actingAsRole($role, ['office_id' => Office::factory()->create()->id]);

    $this->post(route('clients.store'), [
        'name' => 'Shared client',
        'phone' => '0661 22 33 44',
    ])->assertSessionHasNoErrors()->assertRedirect(route('clients.show', Client::query()->latest('id')->value('id')));

    expect(Client::query()->where('name', 'Shared client')->exists())->toBeTrue();
})->with([
    'owner' => [Role::Owner],
    'finance' => [Role::Finance],
    'account manager' => [Role::AccountManager],
]);

test('a client can be updated and soft deleted', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();

    $this->patch(route('clients.update', $client), [
        'name' => 'Renamed client',
        'phone' => '0550 99 88 77',
    ])->assertRedirect(route('clients.show', $client))->assertStatus(303);

    expect($client->fresh()->name)->toBe('Renamed client')
        ->and($client->fresh()->phone)->toBe('213550998877');

    $this->delete(route('clients.destroy', $client))
        ->assertRedirect(route('clients.index'))
        ->assertStatus(303);

    $this->assertSoftDeleted($client);

    expect(fn () => $client->forceDelete())->toThrow(LogicException::class);
});

test('clients can be searched by name or phone', function () {
    $this->actingAsRole(Role::Owner);
    $match = Client::factory()->create([
        'name' => 'Alpha Telecom',
        'phone' => '213550111222',
    ]);
    Client::factory()->create([
        'name' => 'Beta Hosting',
        'phone' => '213661333444',
    ]);

    $this->get(route('clients.index', ['q' => 'alpha']))
        ->assertInertia(fn (Assert $page) => $page->has('clients', 1)->where('clients.0.id', $match->id));

    $this->get(route('clients.index', ['q' => '0550 11']))
        ->assertInertia(fn (Assert $page) => $page->has('clients', 1)->where('clients.0.id', $match->id));

    $this->get(route('clients.index', ['q' => '0661']))
        ->assertInertia(fn (Assert $page) => $page->has('clients', 1));
});

test('every user sees and edits every client, whatever their role or office', function (Role $role) {
    $this->actingAsRole($role, ['office_id' => Office::factory()->create()->id]);
    $clients = Client::factory()->count(3)->create();

    $this->get(route('clients.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('clients', 3)
            ->where('clients.0.abilities', ['view' => true, 'update' => true, 'delete' => true]));

    foreach ($clients as $client) {
        $this->get(route('clients.show', $client))->assertOk();
    }
})->with([
    'owner' => [Role::Owner],
    'finance' => [Role::Finance],
    'account manager' => [Role::AccountManager],
]);

test('a client page shows the profile with no manager or office', function () {
    $this->actingAsRole(Role::AccountManager, ['office_id' => Office::factory()->create()->id]);
    $client = Client::factory()->create();

    $this->get(route('clients.show', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/Show')
            ->where('client.id', $client->id)
            ->where('client.phoneDisplay', Phone::formatLocal($client->phone))
            ->missing('client.accountManagerId')
            ->missing('client.officeId'));
});

test('a restricted user sees every contract of a client, and only the payments made into their office', function () {
    $office = Office::factory()->create();
    $client = Client::factory()->create();
    $contract = Contract::factory()->create(['client_id' => $client->id]);
    Contract::factory()->create(['client_id' => $client->id]);
    $due = Due::factory()->forClient($client)->create(['contract_id' => $contract->id]);
    $here = Payment::factory()->create(['due_id' => $due->id, 'account_id' => Account::factory()->forOffice($office)->create()->id]);
    Payment::factory()->create(['due_id' => $due->id, 'account_id' => Account::factory()->create()->id]);
    $this->actingAsRole(Role::Finance, ['office_id' => $office->id]);

    $this->get(route('clients.show', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('billing.contracts', 2)
            ->has('billing.payments', 1)
            ->where('billing.payments.0.id', $here->id)
            // The total agrees with the dues: every payment, whichever office received it.
            ->where('billing.totalCollectedCents', $here->amount_cents * 2));
});

test('the CSV template can be downloaded', function () {
    $this->actingAsRole(Role::Owner);

    $this->get(route('clients.import.template'))
        ->assertOk()
        ->assertDownload('clients-template.csv');
});

test('account managers cannot import clients', function () {
    $this->actingAsRole(Role::AccountManager);

    $this->get(route('clients.import'))->assertForbidden();
    $this->get(route('clients.import.template'))->assertForbidden();
});

test('a CSV preview separates valid, invalid and duplicate rows', function () {
    $this->actingAsRole(Role::Owner);
    Client::factory()->create(['phone' => '213661000000']);

    $contents = clientCsv(
        ['name', 'contact', 'phone', 'email', 'address', 'notes'],
        [
            ['Alpha', 'Ali', '0550 11 22 33', 'alpha@test.dz', 'Algiers', ''],
            ['Bad phone', '', '0190 00 00 00', '', '', ''],
            ['Bad email', '', '0770 11 22 33', 'not-an-email', '', ''],
            ['Existing phone', '', '0661 00 00 00', '', '', ''],
            ['Duplicate in file', '', '0550 11 22 33', '', '', ''],
            ['Landline', '', '021 23 45 67', '', '', ''],
        ],
    );

    $response = $this->post(route('clients.import.preview'), [
        'file' => clientCsvFile($contents),
    ])->assertStatus(303);

    $token = importToken((string) $response->headers->get('Location'));

    $this->get(route('clients.import.show', $token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('clients/Import')
            ->where('preview.validCount', 2)
            ->where('preview.invalidCount', 2)
            ->where('preview.duplicateCount', 2)
            ->has('preview.rows', 6)
            ->where('preview.rows.0.status', 'valid')
            ->where('preview.rows.1.status', 'invalid')
            ->where('preview.rows.1.reason', 'Enter a valid Algerian phone number, for example 0550 12 34 56 or 021 23 45 67.')
            ->where('preview.rows.2.status', 'invalid')
            ->where('preview.rows.3.status', 'duplicate')
            ->where('preview.rows.4.status', 'duplicate')
            ->where('preview.rows.5.status', 'valid')
            ->where('preview.rows.5.phoneDisplay', '021 23 45 67'));
});

test('a CSV row without a phone is a duplicate when its name is already a client or an earlier row', function () {
    $this->actingAsRole(Role::Owner);
    Client::factory()->create(['name' => 'Atlas Travel', 'phone' => null]);
    $contents = clientCsv(['name', 'phone'], [['ATLAS TRAVEL', ''], ['New Shop', ''], ['new  shop', ''], ['Late Comer', '']]);

    $token = importToken((string) $this->post(route('clients.import.preview'), ['file' => clientCsvFile($contents)])->headers->get('Location'));

    $this->get(route('clients.import.show', $token))
        ->assertInertia(fn (Assert $page) => $page
            ->where('preview.validCount', 2)
            ->where('preview.duplicateCount', 2)
            ->where('preview.rows.0.reason', 'A client with this name already exists: Atlas Travel.')
            ->where('preview.rows.2.reason', 'Same name as line 3.'));

    // Added by someone else between the preview and the confirmation.
    Client::factory()->create(['name' => 'Late Comer', 'phone' => null]);

    $this->post(route('clients.import.confirm'), ['token' => $token])
        ->assertSessionHas('success', 'Imported 1 client. 1 skipped because the same client was added in the meantime.');

    expect(Client::query()->where('name', 'New Shop')->count())->toBe(1)
        ->and(Client::query()->where('name', 'Late Comer')->count())->toBe(1)
        ->and(Client::query()->where('name', 'Atlas Travel')->count())->toBe(1);

    // The same file a second time adds nobody.
    $again = importToken((string) $this->post(route('clients.import.preview'), ['file' => clientCsvFile($contents)])->headers->get('Location'));

    $this->get(route('clients.import.show', $again))
        ->assertInertia(fn (Assert $page) => $page->where('preview.validCount', 0));
});

test('a CSV import needs no phone, like the client form', function () {
    $this->actingAsRole(Role::Owner);
    $contents = clientCsv(
        ['name', 'phone'],
        [
            ['No phone one', ''],
            ['No phone two', ''],
            ['Alpha', '0550 11 22 33'],
        ],
    );

    $response = $this->post(route('clients.import.preview'), ['file' => clientCsvFile($contents)])->assertStatus(303);
    $token = importToken((string) $response->headers->get('Location'));

    // Two rows without a phone are two clients, not the same number twice.
    $this->get(route('clients.import.show', $token))
        ->assertInertia(fn (Assert $page) => $page->where('preview.validCount', 3)->where('preview.duplicateCount', 0));

    $this->post(route('clients.import.confirm'), ['token' => $token])
        ->assertSessionHas('success', 'Imported 3 clients.');

    expect(Client::query()->whereNull('phone')->pluck('name')->sort()->values()->all())->toBe(['No phone one', 'No phone two']);

    // A file with no phone column at all is fine too.
    $response = $this->post(route('clients.import.preview'), ['file' => clientCsvFile("name,email\nBeta,beta@test.dz\n")])
        ->assertSessionHasNoErrors()
        ->assertStatus(303);

    $this->get(route('clients.import.show', importToken((string) $response->headers->get('Location'))))
        ->assertInertia(fn (Assert $page) => $page->where('preview.validCount', 1));
});

test('confirming an import inserts only the valid rows and consumes the preview', function () {
    $this->actingAsRole(Role::Owner);
    // A file made from the old template still has an account manager column: it is ignored.
    $contents = clientCsv(
        ['name', 'phone', 'account_manager_email'],
        [
            ['Alpha', '0550 11 22 33', 'manager@khazna.test'],
            ['Broken', 'not a phone', 'manager@khazna.test'],
        ],
    );

    $response = $this->post(route('clients.import.preview'), [
        'file' => clientCsvFile($contents),
    ])->assertStatus(303);

    $token = importToken((string) $response->headers->get('Location'));

    $this->post(route('clients.import.confirm'), ['token' => $token])
        ->assertRedirect(route('clients.index'))
        ->assertStatus(303);

    $client = Client::query()->where('name', 'Alpha')->firstOrFail();

    expect($client->phone)->toBe('213550112233')
        ->and(Client::query()->count())->toBe(1);

    $this->post(route('clients.import.confirm'), ['token' => $token])
        ->assertRedirect(route('clients.import'))
        ->assertSessionHas('error');

    expect(Client::query()->count())->toBe(1);
});

test('CSV imports reject bad encodings and missing headers', function () {
    $this->actingAsRole(Role::Owner);

    $utf16 = "\xFF\xFE".mb_convert_encoding("name,phone\nAlpha,0550 11 22 33\n", 'UTF-16LE', 'UTF-8');

    $this->post(route('clients.import.preview'), [
        'file' => clientCsvFile($utf16),
    ])->assertSessionHasErrors('file');

    $this->post(route('clients.import.preview'), [
        'file' => clientCsvFile("phone,email\n0550 11 22 33,alpha@test.dz\n"),
    ])->assertSessionHasErrors(['file' => 'The CSV is missing the required column: name.']);
});

test('a CSV import accepts semicolon delimiters and a UTF-8 BOM', function () {
    $this->actingAsRole(Role::Owner);

    $contents = "\xEF\xBB\xBF".clientCsv(
        ['name', 'phone'],
        [['Alpha', '0550 11 22 33']],
        ';',
    );

    $response = $this->post(route('clients.import.preview'), [
        'file' => clientCsvFile($contents),
    ])->assertStatus(303);

    $token = importToken((string) $response->headers->get('Location'));

    $this->get(route('clients.import.show', $token))
        ->assertInertia(fn (Assert $page) => $page->where('preview.validCount', 1));
});

test('a CSV import file is limited to five megabytes', function () {
    $this->actingAsRole(Role::Owner);

    $this->post(route('clients.import.preview'), [
        'file' => UploadedFile::fake()->create('clients.csv', 6000, 'text/csv'),
    ])->assertSessionHasErrors('file');
});

test('a phone added between the preview and the confirm is skipped, not duplicated', function () {
    $this->actingAsRole(Role::Owner);
    $contents = clientCsv(
        ['name', 'phone'],
        [
            ['Alpha', '0550 11 22 33'],
            ['Beta', '0661 44 55 66'],
        ],
    );

    $response = $this->post(route('clients.import.preview'), ['file' => clientCsvFile($contents)]);
    $token = importToken((string) $response->headers->get('Location'));

    // Someone adds Alpha's number by hand after the preview was made.
    Client::factory()->create(['name' => 'Alpha (manual)', 'phone' => '213550112233']);

    $this->post(route('clients.import.confirm'), ['token' => $token])
        ->assertRedirect(route('clients.index'))
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'Imported 1 client') && str_contains($message, '1 skipped'));

    expect(Client::query()->where('phone', '213550112233')->count())->toBe(1)
        ->and(Client::query()->where('name', 'Beta')->exists())->toBeTrue();
});

test('the CSV template keeps its example address in one column', function () {
    $this->actingAsRole(Role::Owner);

    $csv = $this->get(route('clients.import.template'))->getContent();
    $rows = array_map(fn (string $line): array => str_getcsv($line, ',', '"', '\\'), array_values(array_filter(explode("\n", (string) $csv))));

    expect($rows[0])->toHaveCount(6)
        ->and($rows[1])->toHaveCount(6)
        ->and($rows[1][4])->toBe('1 Example street, Algiers');
});
