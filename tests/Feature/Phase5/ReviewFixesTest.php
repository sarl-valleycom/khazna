<?php

use App\Enums\ClientEventType;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\Office;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

afterEach(fn () => CarbonImmutable::setTestNow());

test('running the backfill after go-live does not copy what the timeline already recorded', function () {
    // Before go-live: a client typed in with no event.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-20 10:00', 'UTC'));
    $old = Client::factory()->create(['name' => 'Before']);

    // After go-live: a client created through the app writes its own event.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00', 'UTC'));
    $this->actingAsRole(Role::Owner);
    $this->post('/clients', ['name' => 'After'])->assertSessionHasNoErrors();
    $new = Client::query()->where('name', 'After')->sole();

    Artisan::call('timeline:backfill');
    Artisan::call('timeline:backfill');

    $added = fn (Client $client) => ClientEvent::query()->where('client_id', $client->id)->where('type', ClientEventType::ClientAdded->value)->count();

    expect($added($old))->toBe(1)
        ->and($added($new))->toBe(1);
});

test('searching a client code finds that client, not every phone with the same digits', function () {
    $this->actingAsRole(Role::Owner);
    $target = Client::factory()->create(['name' => 'Target']);
    $other = Client::factory()->create(['name' => 'Other', 'phone' => '213551'.str_pad((string) $target->id, 6, '0', STR_PAD_LEFT)]);
    Contact::factory()->create(['client_id' => $other->id, 'phone' => '21355'.str_pad((string) $target->id, 7, '0', STR_PAD_LEFT)]);

    $ids = collect($this->get('/clients?q='.$target->code)->viewData('page')['props']['clients'])->pluck('id')->all();

    expect($ids)->toBe([$target->id])
        ->and(collect($this->getJson('/search?q='.$target->code)->json('clients'))->pluck('id')->all())->toBe([$target->id])
        ->and($this->getJson('/search?q='.$target->code)->json('contacts'))->toBe([]);
});

test('the History account name is kept for Khazna, whatever the case', function () {
    $this->actingAsRole(Role::Owner);
    $office = Office::factory()->create();

    $this->post('/accounts', [
        'office_id' => $office->id,
        'name' => 'history (BEFORE khazna)',
        'type' => 'bank',
        'opening_balance_cents' => 0,
        'opening_date' => '2026-01-01',
    ])->assertSessionHasErrors('name');

    expect(Account::query()->count())->toBe(0);
});

test('the last contact is sent with its time zone, so the browser reads the right day', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    // 00:30 in Algiers on 3 Dec is still 2 Dec in UTC.
    Interaction::query()->create([
        'client_id' => $client->id,
        'channel' => 'call',
        'direction' => 'outbound',
        'occurred_at' => CarbonImmutable::parse('2026-12-03 00:30', 'Africa/Algiers')->utc(),
        'summary' => 'Late call',
    ]);

    $this->get('/clients')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('clients.0.lastInteractionAt', '2026-12-02T23:30:00+00:00'));
    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('facts.lastInteractionAt', '2026-12-02T23:30:00+00:00'));
});

test('a change of auto-renew reads yes or no on the timeline', function () {
    expect(ClientEventType::ContractAmended->summary(['changes' => ['auto_renew' => [false, true]]]))
        ->toBe('Contract changed: auto renew no → yes');
});

test('two clients cannot each be the other one\'s group', function () {
    $this->actingAsRole(Role::Owner);
    $a = Client::factory()->create(['name' => 'A']);
    $b = Client::factory()->create(['name' => 'B', 'parent_id' => $a->id]);

    $this->patch("/clients/{$a->id}", ['name' => 'A', 'parent_id' => $b->id])->assertSessionHasErrors('parent_id');

    expect($a->fresh()->parent_id)->toBeNull();
});
