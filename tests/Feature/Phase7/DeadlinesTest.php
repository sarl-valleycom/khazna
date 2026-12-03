<?php

use App\Actions\Dues\GenerateDues;
use App\Actions\Payments\RecordPayment;
use App\Data\PaymentInput;
use App\Enums\ClientEventType;
use App\Enums\DeadlineKind;
use App\Enums\DeadlineSource;
use App\Enums\DeadlineStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Models\Account;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Office;
use App\Models\Service;
use App\Models\ServiceDeadline;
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

function deadlineDay(string $date, int $hour = 9): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'Africa/Algiers')->setTime($hour, 0);
}

/** A live service added through the form, with the dates asked when it goes live. */
function deadlineService(Client $client, ServiceKind $kind, array $overrides = []): Service
{
    $type = ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();

    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => $type->id,
        'status' => 'active',
        'hostname' => $kind->usesHostname() ? 'atlas-travel.com' : null,
        ...$overrides,
    ])->assertSessionHasNoErrors();

    return Service::query()->latest('id')->firstOrFail();
}

test('scenario 3: a registry expiry shows within 30 days, and handling it creates the next one and tells the timeline', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = deadlineService($client, ServiceKind::Domain, ['deadlines' => ['registry_expiry' => '2027-01-10']]);

    $deadline = ServiceDeadline::query()->where('service_id', $domain->id)->sole();
    expect($deadline->kind)->toBe(DeadlineKind::RegistryExpiry)
        ->and($deadline->due_on->toDateString())->toBe('2027-01-10')
        ->and($deadline->status)->toBe(DeadlineStatus::Open);

    CarbonImmutable::setTestNow(deadlineDay('2026-12-10'));
    $this->get('/deadlines?tab=month')->assertInertia(fn (AssertableInertia $page) => $page->component('deadlines/Index')->has('rows', 0));
    $this->get('/deadlines?tab=quarter')->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 1));

    CarbonImmutable::setTestNow(deadlineDay('2026-12-11'));
    $this->get('/deadlines?tab=month')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('rows', 1)
        ->where('rows.0.id', $deadline->id)
        ->where('rows.0.daysLeft', 30)
        ->where('tabs.2.count', 1));

    // A yearly deadline needs its new date, after the old one.
    $this->post("/deadlines/{$deadline->id}/handle", ['note' => 'Paid at the registrar'])->assertSessionHasErrors('next_on');
    $this->post("/deadlines/{$deadline->id}/handle", ['next_on' => '2026-12-31'])->assertSessionHasErrors('next_on');

    $this->post("/deadlines/{$deadline->id}/handle", ['next_on' => '2028-01-10', 'note' => 'Paid at the registrar'])->assertSessionHasNoErrors();

    $deadline->refresh();
    $next = ServiceDeadline::query()->findOrFail($deadline->next_deadline_id);

    expect($deadline->status)->toBe(DeadlineStatus::Handled)
        ->and($deadline->handled_on->toDateString())->toBe('2026-12-11')
        ->and($next->due_on->toDateString())->toBe('2028-01-10')
        ->and($next->status)->toBe(DeadlineStatus::Open)
        ->and($next->kind)->toBe(DeadlineKind::RegistryExpiry);

    $event = ClientEvent::query()->where('type', ClientEventType::DeadlineHandled->value)->sole();
    expect($event->summary)->toStartWith('Domain renewed at the registrar until 10 Jan 2028')
        ->and($event->service_id)->toBe($domain->id);

    // Handled twice is refused.
    $this->post("/deadlines/{$deadline->id}/handle", ['next_on' => '2029-01-10'])->assertSessionHasErrors('next_on');
});

test('scenario 4: a provider expiry before the paid-through date shows the mismatch warning', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = deadlineService($client, ServiceKind::Domain, [
        'deadlines' => ['registry_expiry' => '2027-01-10'],
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-06-02', 'quantity' => 1, 'unit_amount_cents' => 300_000],
    ]);
    $contract = Contract::query()->findOrFail(ContractItem::query()->where('service_id', $domain->id)->sole()->contract_id);
    $due = app(GenerateDues::class)->ensurePeriod($contract, CarbonImmutable::parse('2026-06-02', 'Africa/Algiers'));
    $account = Account::factory()->forOffice(Office::factory()->create())->create(['opening_date' => '2025-01-01']);
    app(RecordPayment::class)->handle(User::query()->firstOrFail(), $due, new PaymentInput(300_000, $account->id, PaymentMethod::Cash, '2026-06-05', null, null, null, false));

    $this->get("/services/{$domain->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('mismatches', ['Client paid through 1 Jun 2027, but the domain expires at the registrar on 10 Jan 2027.']));

    // Renewed at the registrar past the paid-through date: no more warning.
    $deadline = ServiceDeadline::query()->where('service_id', $domain->id)->sole();
    $this->post("/deadlines/{$deadline->id}/handle", ['next_on' => '2028-01-10'])->assertSessionHasNoErrors();
    $this->get("/services/{$domain->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('mismatches', []));
});

test('going live through the status action asks for the dates, and a missing one is listed', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $hosting = deadlineService($client, ServiceKind::Hosting, ['status' => 'in_progress']);
    $domain = deadlineService($client, ServiceKind::Domain, ['status' => 'in_progress', 'hostname' => 'atlas.dz']);

    $this->get("/services/{$hosting->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('deadlinePrompts', [['kind' => 'hosting_expiry', 'label' => 'Hosting plan expiry date']]));

    $this->post("/services/{$hosting->id}/status", ['transition' => 'activate', 'deadlines' => ['hosting_expiry' => '2027-03-01']])->assertSessionHasNoErrors();
    $this->post("/services/{$domain->id}/status", ['transition' => 'activate'])->assertSessionHasNoErrors();

    expect(ServiceDeadline::query()->where('service_id', $hosting->id)->sole()->due_on->toDateString())->toBe('2027-03-01')
        ->and(ServiceDeadline::query()->where('service_id', $domain->id)->count())->toBe(0);

    $this->get('/deadlines?tab=missing')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('missing', 1)
        ->where('missing.0.serviceId', $domain->id)
        ->where('missing.0.kind', 'registry_expiry'));

    $this->post("/services/{$domain->id}/deadlines", ['kind' => 'registry_expiry', 'due_on' => '2027-05-01', 'recurs' => 'yearly'])->assertSessionHasNoErrors();
    $this->post("/services/{$domain->id}/deadlines", ['kind' => 'registry_expiry', 'due_on' => '2027-06-01'])->assertSessionHasErrors('kind');
    $this->get('/deadlines?tab=missing')->assertInertia(fn (AssertableInertia $page) => $page->has('missing', 0));
});

test('the nightly refresh marks passed deadlines missed once, tells who answers for them, and adds target API deadlines', function () {
    $this->actingAsRole(Role::Owner);
    $owner = User::query()->firstOrFail();
    $tech = User::factory()->create(['role' => Role::Technical]);
    $client = Client::factory()->create();
    $hosting = deadlineService($client, ServiceKind::Hosting, ['deadlines' => ['hosting_expiry' => '2026-12-20']]);
    $hosting->update(['assigned_to' => $tech->id]);
    $android = deadlineService($client, ServiceKind::AndroidApp, ['identifier' => 'dz.atlas.app']);

    // The Android app got Google Play's target API date when it went live.
    $target = ServiceDeadline::query()->where('service_id', $android->id)->sole();
    expect($target->kind)->toBe(DeadlineKind::StoreTargetApi)
        ->and($target->due_on->toDateString())->toBe('2027-08-31');

    // 14 Dec: the hosting expiry is 6 days away, so the technician hears about it once.
    CarbonImmutable::setTestNow(deadlineDay('2026-12-14', 2));
    $this->artisan('deadlines:refresh')->assertSuccessful();
    $this->artisan('deadlines:refresh')->assertSuccessful();
    expect($tech->notifications()->where('type', 'deadline_soon')->count())->toBe(1);

    CarbonImmutable::setTestNow(deadlineDay('2026-12-21', 2));
    $this->artisan('deadlines:refresh')->assertSuccessful();
    $this->artisan('deadlines:refresh')->assertSuccessful();

    $deadline = ServiceDeadline::query()->where('service_id', $hosting->id)->sole();
    expect($deadline->status)->toBe(DeadlineStatus::Missed)
        ->and(ClientEvent::query()->where('type', ClientEventType::DeadlineMissed->value)->count())->toBe(1)
        ->and(ClientEvent::query()->where('type', ClientEventType::DeadlineMissed->value)->sole()->importance)->toBe(3)
        ->and($tech->notifications()->where('type', 'deadline_missed')->count())->toBe(1)
        ->and($owner->notifications()->where('type', 'deadline_missed')->count())->toBe(1);

    // Still to handle: overdue on the deadlines page, and handled late it is done.
    $this->get('/deadlines?tab=overdue')->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 1)->where('rows.0.status', 'missed'));
    $this->post("/deadlines/{$deadline->id}/handle", ['next_on' => '2027-12-20'])->assertSessionHasNoErrors();
    expect($deadline->refresh()->status)->toBe(DeadlineStatus::Handled);

    // Dismissed for this date ("the client handles it"): it stays dismissed.
    $target->update(['status' => DeadlineStatus::Dismissed, 'handled_on' => '2026-12-21']);
    $this->artisan('deadlines:refresh')->assertSuccessful();
    expect(ServiceDeadline::query()->where('service_id', $android->id)->pending()->count())->toBe(0);

    // An Android app with only last year's deadline gets this year's.
    $target->update(['due_on' => '2026-08-31', 'status' => DeadlineStatus::Handled]);
    $this->artisan('deadlines:refresh')->assertSuccessful();
    expect(ServiceDeadline::query()->where('service_id', $android->id)->where('status', 'open')->sole()->due_on->toDateString())->toBe('2027-08-31');
});

test('one Apple membership: handling it on one app handles it on every app of the team (DL-04)', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $other = Client::factory()->create();
    $details = ['apple_team_owner' => 'us', 'apple_team_id' => 'abcde12345'];

    $first = deadlineService($client, ServiceKind::IosApp, ['identifier' => 'dz.atlas.one', 'details' => $details, 'deadlines' => ['store_membership' => '2027-03-15']]);
    // A second app on the same team takes the team's date without asking.
    $second = deadlineService($other, ServiceKind::IosApp, ['identifier' => 'dz.atlas.two', 'details' => $details]);
    // Another team's app is not touched.
    $third = deadlineService($other, ServiceKind::IosApp, ['identifier' => 'dz.atlas.three', 'details' => ['apple_team_owner' => 'us', 'apple_team_id' => 'ZZZZZ99999'], 'deadlines' => ['store_membership' => '2027-03-15']]);
    // The client's own team: no membership of ours.
    $fourth = deadlineService($other, ServiceKind::IosApp, ['identifier' => 'dz.atlas.four', 'details' => ['apple_team_owner' => 'client']]);

    expect($first->details['apple_team_id'])->toBe('ABCDE12345')
        ->and(ServiceDeadline::query()->where('service_id', $second->id)->sole()->due_on->toDateString())->toBe('2027-03-15')
        ->and(ServiceDeadline::query()->where('service_id', $fourth->id)->count())->toBe(0);

    $membership = ServiceDeadline::query()->where('service_id', $first->id)->sole();
    $this->post("/deadlines/{$membership->id}/handle", ['next_on' => '2028-03-15'])->assertSessionHasNoErrors();

    foreach ([$first, $second] as $app) {
        expect(ServiceDeadline::query()->where('service_id', $app->id)->pending()->sole()->due_on->toDateString())->toBe('2028-03-15');
    }

    expect(ServiceDeadline::query()->where('service_id', $third->id)->pending()->sole()->due_on->toDateString())->toBe('2027-03-15')
        ->and(ClientEvent::query()->where('type', ClientEventType::DeadlineHandled->value)->count())->toBe(2);
});

test('a deadline can be dismissed with a reason, and only by someone who manages services', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = deadlineService($client, ServiceKind::Domain, ['deadlines' => ['registry_expiry' => '2027-01-10']]);
    $deadline = ServiceDeadline::query()->where('service_id', $domain->id)->sole();

    $this->actingAsRole(Role::Finance);
    $this->get('/deadlines')->assertOk();
    $this->post("/deadlines/{$deadline->id}/dismiss", ['reason' => 'The client renews it himself'])->assertForbidden();

    $this->actingAsRole(Role::Technical);
    $this->post("/deadlines/{$deadline->id}/dismiss", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("/deadlines/{$deadline->id}/dismiss", ['reason' => 'The client renews it himself'])->assertSessionHasNoErrors();

    expect($deadline->refresh()->status)->toBe(DeadlineStatus::Dismissed)
        ->and($deadline->handled_note)->toBe('The client renews it himself')
        ->and($deadline->source)->toBe(DeadlineSource::Manual);
});
