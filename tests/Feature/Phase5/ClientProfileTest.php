<?php

use App\Actions\Dues\BuildDueReminder;
use App\Enums\ClientLifecycle;
use App\Enums\ClientSource;
use App\Enums\ContractStatus;
use App\Enums\Language;
use App\Enums\Role;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

test('a client needs only a name, gets its code, and a placeholder-free profile', function () {
    $this->actingAsRole(Role::Owner);

    $this->post('/clients', [
        'name' => '  Atlas Logistique ',
        'kind' => 'company',
        'legal_name' => 'SARL Atlas',
        'client_since' => '2019-06-15',
        'client_since_precision' => 'year',
        'source' => 'referral',
        'nif' => '0012 3456 7890 123',
        'tags' => ['VIP', 'Government', 'vip'],
    ])->assertSessionHasNoErrors();

    $client = Client::query()->sole();

    expect($client->name)->toBe('Atlas Logistique')
        ->and($client->code)->toBe(sprintf('C-%04d', $client->id))
        ->and($client->phone)->toBeNull()
        ->and($client->lifecycle)->toBe(ClientLifecycle::Prospect)
        // Known to the year: stored on the first day of that year.
        ->and($client->client_since->toDateString())->toBe('2019-01-01')
        ->and($client->nif)->toBe('001234567890123')
        ->and($client->tags->pluck('name')->sort()->values()->all())->toBe(['Government', 'VIP'])
        ->and(Tag::query()->count())->toBe(2);
});

test('legal identifiers are neither shown to nor changed by someone without access to them', function () {
    $client = Client::factory()->create(['nif' => '111', 'rib' => '00799999']);
    $this->actingAsRole(Role::AccountManager);

    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('client.legal', null)
        ->where('canEditLegal', false));

    $this->patch("/clients/{$client->id}", ['name' => 'Renamed', 'nif' => '999', 'rib' => '1'])->assertSessionHasNoErrors();

    expect($client->fresh()->only(['name', 'nif', 'rib']))->toBe(['name' => 'Renamed', 'nif' => '111', 'rib' => '00799999']);
});

test('legal identifiers must be digits of the right length, and a website must look like one', function () {
    $this->actingAsRole(Role::Owner);

    $this->post('/clients', [
        'name' => 'Bad identifiers', 'kind' => 'company',
        'nif' => 'abc', 'nis' => '123', 'ai' => '12', 'rib' => '123', 'website' => 'not a site',
    ])->assertSessionHasErrors([
        'nif' => 'The NIF is 15 digits (20 for some older ones). Use digits only; spaces are fine.',
        'nis' => 'The NIS is 15 digits. Use digits only; spaces are fine.',
        'ai' => 'The AI (article d\'imposition) is 11 digits. Use digits only; spaces are fine.',
        'rib' => 'The RIB is 20 digits. Use digits only; spaces are fine.',
        'website' => 'Enter a website like example.dz or https://www.example.dz.',
    ]);

    expect(Client::query()->count())->toBe(0);

    $this->post('/clients', [
        'name' => 'Good identifiers', 'kind' => 'company',
        'nif' => '0012 3456 7890 123',
        'nis' => '0 997 1601 00360 46',
        'ai' => '16 01 6050 512',
        'rib' => '007 99999 0000123456 78',
        'rc' => ' 16/00-0123456 B 12 ',
        'website' => 'https://www.example.dz/contact',
    ])->assertSessionHasNoErrors();

    $client = Client::query()->sole();

    expect($client->only(['nif', 'nis', 'ai', 'rib', 'rc', 'website']))->toBe([
        'nif' => '001234567890123',
        'nis' => '099716010036046',
        'ai' => '16016050512',
        'rib' => '00799999000012345678',
        'rc' => '16/000123456B12',
        'website' => 'https://www.example.dz/contact',
    ]);

    // An older 20-digit NIF and a bare domain are fine; a script is not a website.
    $this->patch("/clients/{$client->id}", ['name' => 'Good identifiers', 'nif' => '1234 5678 9012 3456 7890', 'website' => 'example.dz'])
        ->assertSessionHasNoErrors();
    $this->patch("/clients/{$client->id}", ['name' => 'Good identifiers', 'website' => 'javascript:alert(document.domain)'])
        ->assertSessionHasErrors('website');

    expect($client->fresh()->only(['nif', 'website']))->toBe(['nif' => '12345678901234567890', 'website' => 'example.dz']);
});

test('a phone, website or legal identifier saved before the checks does not block editing the other fields', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create(['name' => 'Old data', 'kind' => 'company']);
    // Saved before the checks existed (an old import, an earlier version of the form).
    DB::table('clients')->where('id', $client->id)->update(['phone' => '0666 26 26 26 / 05', 'website' => 'not a site', 'nif' => 'ABC', 'rib' => '123']);
    $contact = Contact::factory()->create(['client_id' => $client->id, 'name' => 'Samir', 'phone' => 'ask the office']);

    // The edit forms send the stored values back as they are.
    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('client.phoneDisplay', '0666 26 26 26 / 05')
        ->where('contacts.0.phoneDisplay', 'ask the office'));

    $this->patch("/clients/{$client->id}", [
        'name' => 'Renamed', 'phone' => '0666 26 26 26 / 05', 'website' => 'not a site', 'nif' => 'ABC', 'rib' => '123',
    ])->assertSessionHasNoErrors();
    $this->patch("/clients/{$client->id}/contacts/{$contact->id}", ['name' => 'Samir B.', 'phone' => 'ask the office'])
        ->assertSessionHasNoErrors();

    expect($client->fresh()->only(['name', 'phone', 'website', 'nif', 'rib']))
        ->toBe(['name' => 'Renamed', 'phone' => '0666 26 26 26 / 05', 'website' => 'not a site', 'nif' => 'ABC', 'rib' => '123'])
        ->and($contact->fresh()->only(['name', 'phone']))->toBe(['name' => 'Samir B.', 'phone' => 'ask the office']);

    // A changed value is checked; an emptied one is cleared.
    $this->patch("/clients/{$client->id}", ['name' => 'Renamed', 'phone' => '0666 26 26 2', 'nif' => 'ABCD'])
        ->assertSessionHasErrors(['phone', 'nif']);
    $this->patch("/clients/{$client->id}/contacts/{$contact->id}", ['name' => 'Samir B.', 'phone' => 'call the office'])
        ->assertSessionHasErrors('phone');
    $this->patch("/clients/{$client->id}/contacts/{$contact->id}", ['name' => 'Samir B.', 'phone' => ''])
        ->assertSessionHasNoErrors();

    expect($contact->fresh()->phone)->toBeNull();
});

test('a referrer is dropped when the source is no longer a referral', function () {
    $this->actingAsRole(Role::Owner);
    $referrer = Client::factory()->create(['name' => 'Referrer']);
    $client = Client::factory()->create(['name' => 'Referred', 'source' => 'referral', 'referred_by_client_id' => $referrer->id]);

    // The form still holds the old referrer, hidden once the source changed.
    $this->patch("/clients/{$client->id}", ['name' => 'Referred', 'source' => 'website', 'referred_by_client_id' => $referrer->id])
        ->assertSessionHasNoErrors();

    expect($client->fresh()->only(['source', 'referred_by_client_id']))->toBe(['source' => ClientSource::Website, 'referred_by_client_id' => null]);

    // A hidden referrer is not checked either, even one that would be refused.
    $this->patch("/clients/{$client->id}", ['name' => 'Referred', 'source' => null, 'referred_by_client_id' => $client->id])
        ->assertSessionHasNoErrors();

    expect($client->fresh()->referred_by_client_id)->toBeNull();

    // For a referral it is kept, and checked.
    $this->patch("/clients/{$client->id}", ['name' => 'Referred', 'source' => 'referral', 'referred_by_client_id' => $client->id])
        ->assertSessionHasErrors(['referred_by_client_id' => 'A client cannot refer itself.']);
    $this->patch("/clients/{$client->id}", ['name' => 'Referred', 'source' => 'referral', 'referred_by_client_id' => $referrer->id])
        ->assertSessionHasNoErrors();

    expect($client->fresh()->referred_by_client_id)->toBe($referrer->id);
});

test('a contact can have a landline, which is never offered for WhatsApp', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();

    $this->post("/clients/{$client->id}/contacts", ['name' => 'Accounts office', 'phone' => '021 23 45 67', 'phone_is_whatsapp' => true])
        ->assertSessionHasNoErrors();
    $this->post("/clients/{$client->id}/contacts", ['name' => 'Samir', 'phone' => '0550 11 22 33', 'phone_is_whatsapp' => true])
        ->assertSessionHasNoErrors();

    $office = Contact::query()->where('name', 'Accounts office')->sole();

    expect($office->phone)->toBe('21321234567')
        ->and($office->phone_is_whatsapp)->toBeFalse();

    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('contacts', fn ($contacts): bool => collect($contacts)->pluck('whatsappUrl', 'name')->all() === [
            'Accounts office' => null,
            'Samir' => 'https://wa.me/213550112233',
        ])
        ->where('contacts.0.phoneDisplay', '021 23 45 67'));
});

test('a client becomes active with its first live contract and former when the last one ends', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();

    $this->post('/contracts', [
        'type' => 'saas_renewal', 'client_id' => $client->id, 'supplier_id' => null, 'category_id' => null,
        'amount_cents' => 100_000, 'cycle' => 'yearly', 'starts_on' => now()->addMonth()->toDateString(), 'ends_on' => null, 'auto_renew' => true,
    ])->assertSessionHasNoErrors();
    expect($client->fresh()->lifecycle)->toBe(ClientLifecycle::Active);

    $contract = Contract::query()->sole();
    $this->patch("/contracts/{$contract->id}/status", ['status' => ContractStatus::Canceled->value, 'reason' => 'Moved away'])->assertSessionHasNoErrors();

    expect($client->fresh()->lifecycle)->toBe(ClientLifecycle::Former)
        ->and(ClientEvent::query()->where('type', 'client.lifecycle_changed')->pluck('summary')->all())
        ->toBe(['Became an active client', 'Became a former client: nothing is running any more']);
});

test('the nightly lifecycle refresh fixes a client whose status drifted', function () {
    $client = Client::factory()->create(['lifecycle' => ClientLifecycle::Prospect]);
    Contract::factory()->create(['client_id' => $client->id, 'status' => ContractStatus::Active]);

    $this->artisan('clients:refresh-lifecycle')->assertSuccessful();

    expect($client->fresh()->lifecycle)->toBe(ClientLifecycle::Active);
});

test('the client list filters by status, tag and missing data, and finds a client by code, NIF or a contact\'s phone', function () {
    $this->actingAsRole(Role::Owner);
    $placeholder = '213666262626';
    $fake = Client::factory()->count(3)->create(['phone' => $placeholder]);
    $real = Client::factory()->create(['name' => 'Real One', 'phone' => '213550309200', 'nif' => '000123', 'lifecycle' => ClientLifecycle::Active]);
    $real->tags()->attach(Tag::query()->create(['name' => 'VIP']));
    Contact::factory()->create(['client_id' => $fake[0]->id, 'name' => 'Karim', 'phone' => '213771112233']);

    $ids = fn (string $query) => collect($this->get('/clients?'.$query)->viewData('page')['props']['clients'])->pluck('id')->sort()->values()->all();

    expect($ids('missing=phone'))->toBe($fake->pluck('id')->sort()->values()->all())
        ->and($ids('lifecycle=active'))->toBe([$real->id])
        ->and($ids('tag='.Tag::query()->value('id')))->toBe([$real->id])
        ->and($ids('q='.$real->code))->toBe([$real->id])
        ->and($ids('q=000123'))->toBe([$real->id])
        ->and($ids('q=0771112233'))->toBe([$fake[0]->id])
        ->and($ids('q=Karim'))->toBe([$fake[0]->id]);
});

test('only people who may read NIFs find a client by one or filter companies without one', function () {
    $withNif = Client::factory()->create(['name' => 'Atlas', 'kind' => 'company', 'nif' => '000187654321', 'phone' => null]);
    $withoutNif = Client::factory()->create(['name' => 'Sodacom', 'kind' => 'company', 'nif' => null]);

    $ids = fn (string $query) => collect($this->get('/clients?'.$query)->viewData('page')['props']['clients'])->pluck('id')->sort()->values()->all();
    $found = fn () => collect($this->getJson('/search?q=87654321')->json('clients'))->pluck('id')->all();

    $this->actingAsRole(Role::Finance);
    expect($ids('q=87654321'))->toBe([$withNif->id])
        ->and($found())->toBe([$withNif->id])
        ->and($ids('missing=nif'))->toBe([$withoutNif->id]);

    foreach ([Role::AccountManager, Role::Technical] as $role) {
        $this->actingAsRole($role);

        expect($ids('q=87654321'))->toBe([])
            ->and($found())->toBe([])
            // The filter is not theirs: it is ignored, so the list is not narrowed by it.
            ->and($ids('missing=nif'))->toBe(collect([$withNif->id, $withoutNif->id])->sort()->values()->all());
    }
});

test('money columns of the client list exist only for people who see money', function () {
    $client = Client::factory()->create();
    Due::factory()->forClient($client)->create(['amount_due_cents' => 400_000, 'amount_paid_cents' => 100_000, 'status' => 'partial']);

    $this->actingAsRole(Role::AccountManager);
    $this->get('/clients')->assertInertia(fn (AssertableInertia $page) => $page->where('clients.0.openBalanceCents', 300_000));

    $this->actingAsRole(Role::Technical);
    $this->get('/clients')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('clients.0.openBalanceCents', null)
        ->where('clients.0.nextDueOn', null)
        ->where('canSeeMoney', false));
});

test('the data quality page finds shared placeholder numbers and clears one from every client', function () {
    $this->actingAsRole(Role::Owner);
    $fake = Client::factory()->count(3)->create(['phone' => '213666666666']);
    Client::factory()->create(['phone' => '213550309200']);

    $this->get('/clients/data-quality')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('placeholderPhones', 1)
        ->where('placeholderPhones.0.clients', 3)
        ->has('withoutPhone', 3));

    // A real number shared by fewer clients is not a placeholder and cannot be cleared here.
    $this->post('/clients/data-quality/clear-phone', ['phone' => '213550309200'])->assertStatus(422);

    $this->post('/clients/data-quality/clear-phone', ['phone' => '213666666666'])->assertRedirect();

    expect(Client::query()->whereIn('id', $fake->pluck('id'))->whereNotNull('phone')->count())->toBe(0)
        ->and(ClientEvent::query()->where('type', 'client.updated')->count())->toBe(3);

    $this->actingAsRole(Role::Technical);
    $this->get('/clients/data-quality')->assertForbidden();
});

test('contacts: one primary at a time, people who leave stay in the history', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();

    $this->post("/clients/{$client->id}/contacts", ['name' => 'Samir', 'phone' => '0550 11 22 33'])->assertSessionHasNoErrors();
    $this->post("/clients/{$client->id}/contacts", ['name' => 'Nadia', 'job_title' => 'Accountant', 'is_primary' => true, 'is_billing' => true])->assertSessionHasNoErrors();

    [$samir, $nadia] = Contact::query()->orderBy('id')->get()->all();
    expect($samir->is_primary)->toBeFalse()
        ->and($nadia->is_primary)->toBeTrue()
        ->and($samir->phone)->toBe('213550112233');

    $this->post("/clients/{$client->id}/contacts/{$nadia->id}/left", [])->assertSessionHasNoErrors();

    expect($nadia->fresh()->left_on)->not->toBeNull()
        ->and($nadia->fresh()->is_primary)->toBeFalse()
        ->and($samir->fresh()->is_primary)->toBeTrue()
        ->and(ClientEvent::query()->where('type', 'contact.left')->value('summary'))->toBe('Nadia left the company');

    // Another client's contact cannot be edited through this client.
    $other = Contact::factory()->create();
    $this->patch("/clients/{$client->id}/contacts/{$other->id}", ['name' => 'x'])->assertNotFound();
});

test('a payment reminder goes to the billing contact first, then the primary, then the main line', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create(['phone' => '213550000001']);
    $due = Due::factory()->forClient($client)->create();
    $build = app(BuildDueReminder::class);

    expect($build->handle($owner, $due)['url'])->toStartWith('https://wa.me/213550000001');

    Contact::factory()->create(['client_id' => $client->id, 'is_primary' => true, 'phone' => '213550000002']);
    expect($build->handle($owner, $due)['url'])->toStartWith('https://wa.me/213550000002');

    Contact::factory()->create(['client_id' => $client->id, 'is_billing' => true, 'phone' => '213550000003']);
    expect($build->handle($owner, $due)['url'])->toStartWith('https://wa.me/213550000003')
        ->and(ClientEvent::query()->where('type', 'reminder.sent')->count())->toBe(3);
});

test('global search finds clients and people, and nothing for a guest', function () {
    $client = Client::factory()->create(['name' => 'Sodacom', 'phone' => null]);
    Contact::factory()->create(['client_id' => $client->id, 'name' => 'Hakim', 'phone' => '213550309200']);

    $this->getJson('/search?q=soda')->assertUnauthorized();

    $this->actingAsRole(Role::Technical);
    $this->getJson('/search?q=soda')->assertJsonPath('clients.0.name', 'Sodacom');
    $this->getJson('/search?q=0550309')->assertJsonPath('contacts.0.name', 'Hakim')->assertJsonPath('contacts.0.clientName', 'Sodacom');
    $this->getJson('/search?q=s')->assertExactJson(['clients' => [], 'contacts' => [], 'services' => []]);
});

test('messages can be in Mozabite (Tumzabt) for a client and for one of its people', function () {
    $this->actingAsRole(Role::Owner);

    $this->post('/clients', ['name' => 'Ghardaia client', 'preferred_language' => 'mzb'])->assertSessionHasNoErrors();
    $client = Client::query()->sole();

    $this->post("/clients/{$client->id}/contacts", ['name' => 'Bakir', 'preferred_language' => 'mzb'])->assertSessionHasNoErrors();

    expect($client->fresh()->preferred_language)->toBe(Language::Mozabite)
        ->and(Contact::query()->sole()->preferred_language)->toBe(Language::Mozabite)
        ->and(Language::Mozabite->label())->toBe('Mozabite (Tumzabt)');

    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('languages', fn ($languages) => collect($languages)->contains('value', 'mzb')));
});
