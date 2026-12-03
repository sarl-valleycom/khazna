<?php

use App\Actions\Deadlines\HandleDeadline;
use App\Actions\Deadlines\MoveTargetApiDeadlines;
use App\Actions\Dues\GenerateDues;
use App\Actions\Monitors\RunDueMonitors;
use App\Actions\Monitors\RunMonitor;
use App\Actions\Payments\RecordPayment;
use App\Actions\Renewals\DeclineRenewal;
use App\Data\PaymentInput;
use App\Enums\ClientEventType;
use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Enums\Cycle;
use App\Enums\DeadlineKind;
use App\Enums\DeadlineStatus;
use App\Enums\MonitorKind;
use App\Enums\MonitorStatus;
use App\Enums\NotificationType;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Mail\DailyDigest;
use App\Models\Account;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Due;
use App\Models\Monitor;
use App\Models\MonitorResult;
use App\Models\Office;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Models\ServiceType;
use App\Models\Setting;
use App\Models\User;
use App\Support\Monitors\CertificateReader;
use App\Support\Monitors\DnsResolver;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Algiers'));
    Http::preventStrayRequests();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function reviewAt(string $moment): void
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($moment, 'Africa/Algiers'));
}

function reviewService(Client $client, ServiceKind $kind, array $overrides = []): Service
{
    $type = ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();

    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => $type->id,
        'status' => 'active',
        'hostname' => 'atlas-travel.com',
        ...$overrides,
    ])->assertSessionHasNoErrors();

    return Service::query()->latest('id')->firstOrFail();
}

/** A website on a yearly contract from 1 Feb 2026, the first year paid: it renews on 1 Feb 2027. */
function reviewPaidWebsite(Client $client): Service
{
    $site = reviewService($client, ServiceKind::Website, [
        'hostname' => 'atlas-travel.dz',
        'since' => '2026-02-01',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-02-01', 'quantity' => 1, 'unit_amount_cents' => 12_000_000],
    ]);
    $contract = reviewContractOf($site);
    $due = app(GenerateDues::class)->ensurePeriod($contract, CarbonImmutable::parse('2026-02-01', 'Africa/Algiers'));
    $account = Account::factory()->forOffice(Office::factory()->create())->create(['opening_date' => '2025-01-01']);
    app(RecordPayment::class)->handle(User::query()->where('role', Role::Owner->value)->firstOrFail(), $due, new PaymentInput($due->remainingCents(), $account->id, PaymentMethod::Cash, '2026-12-01', null, null, null, false));

    return $site;
}

function reviewContractOf(Service $service): Contract
{
    return Contract::query()->findOrFail(ContractItem::query()->where('service_id', $service->id)->current()->sole()->contract_id);
}

test('someone who may not manage services declines a renewal: the services stay live and they are told', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = reviewPaidWebsite($client);
    $contract = reviewContractOf($site);

    $this->actingAsRole(Role::Finance);
    $this->get('/renewals?tab=later')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('rows.0.contractId', $contract->id)
        ->where('rows.0.declineEndsOn', '2027-01-31')
        ->where('rows.0.canEndServices', false));

    $this->post("/renewals/{$contract->id}/decline", ['renewal_on' => '2027-02-01', 'reason' => 'price'])
        ->assertSessionHas('success', fn (string $message): bool => str_contains($message, 'stay live'));

    expect($contract->refresh()->status)->toBe(ContractStatus::Canceled)
        ->and($site->refresh()->scheduled_end_on)->toBeNull()
        ->and($site->status)->toBe(ServiceStatus::Active);
});

test('the end date shown before declining is the one used: paid-through, else the day before the renewal, never past', function () {
    $paidThrough = CarbonImmutable::parse('2027-01-31', 'Africa/Algiers');

    expect(DeclineRenewal::endsOn($paidThrough, '2027-02-01')->toDateString())->toBe('2027-01-31')
        ->and(DeclineRenewal::endsOn(null, '2027-01-12')->toDateString())->toBe('2027-01-11')
        ->and(DeclineRenewal::endsOn(CarbonImmutable::parse('2026-11-30', 'Africa/Algiers'), '2026-12-01')->toDateString())->toBe('2026-12-03');
});

test('a declined service a running contract bills again is not ended by the nightly job', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = reviewPaidWebsite($client);
    $contract = reviewContractOf($site);

    $this->post("/renewals/{$contract->id}/decline", ['renewal_on' => '2027-02-01', 'reason' => 'price'])->assertSessionHasNoErrors();
    expect($site->refresh()->scheduled_end_on->toDateString())->toBe('2027-01-31');

    // The client changed their mind: a new contract bills the site.
    $again = Contract::factory()->create(['client_id' => $client->id, 'type' => ContractType::SaasRenewal, 'cycle' => Cycle::Yearly, 'starts_on' => '2027-02-01', 'status' => ContractStatus::Active]);
    ContractItem::query()->create(['contract_id' => $again->id, 'service_id' => $site->id, 'description' => 'Website', 'quantity' => 1, 'unit_amount_cents' => 12_000_000, 'starts_on' => '2027-02-01']);

    reviewAt('2027-02-01 01:45');
    $this->artisan('services:apply-scheduled-ends')->assertSuccessful();

    expect($site->refresh()->status)->toBe(ServiceStatus::Active)
        ->and($site->scheduled_end_on)->toBeNull();
});

test('the renewal answer and the digest store UTC times', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = reviewPaidWebsite($client);
    $contract = reviewContractOf($site);

    reviewAt('2026-12-03 23:30');
    $this->post("/renewals/{$contract->id}/answer", ['renewal_on' => '2027-02-01', 'state' => 'notified'])->assertSessionHasNoErrors();
    $due = Due::query()->where('contract_id', $contract->id)->whereDate('due_on', '2027-02-01')->sole();
    expect($due->renewal_state_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-03 22:30');

    // A notification at 07:45, after the 07:30 digest, is in the next morning's.
    Mail::fake();
    reviewAt('2026-12-04 07:30');
    app(Notifier::class)->send([$owner], NotificationType::Monitor, 'a', '/monitors', 'First');
    $this->artisan('notifications:digest')->assertSuccessful();
    expect($owner->refresh()->digest_sent_at->utc()->format('H:i'))->toBe('06:30');

    reviewAt('2026-12-04 07:45');
    app(Notifier::class)->send([$owner], NotificationType::Monitor, 'b', '/monitors', 'Arrived at 07:45');
    reviewAt('2026-12-05 07:30');
    $this->artisan('notifications:digest')->assertSuccessful();

    Mail::assertSent(DailyDigest::class, fn (DailyDigest $mail): bool => $mail->hasTo($owner->email)
        && str_contains(json_encode($mail->sections), 'Arrived at 07:45'));
});

test('the dispatcher picks due monitors in SQL, so slow ones never crowd out a due check', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = reviewService($client, ServiceKind::Hosting, ['hostname' => 'atlas-travel.dz']);
    $due = Monitor::query()->where('service_id', $site->id)->sole();
    $due->forceFill(['interval_minutes' => 5, 'last_checked_at' => now()->subMinutes(6), 'next_check_at' => now()->subMinute()])->save();

    // Eleven monitors checked earlier, but not due for hours.
    foreach (range(1, 11) as $i) {
        Monitor::query()->create([
            'service_id' => $site->id, 'kind' => MonitorKind::Http, 'target' => "https://slow{$i}.dz", 'interval_minutes' => 720,
            'enabled' => true, 'status' => MonitorStatus::Up, 'last_checked_at' => now()->subHour(), 'next_check_at' => now()->addHours(11),
        ]);
    }

    Http::fake(['*atlas-travel.dz*' => Http::response('ok', 200)]);

    expect(app(RunDueMonitors::class)->handle(1))->toBe(1)
        ->and(MonitorResult::query()->where('monitor_id', $due->id)->count())->toBe(1)
        ->and($due->refresh()->next_check_at->utc()->format('Y-m-d H:i'))->toBe(now()->utc()->addMinutes(5)->format('Y-m-d H:i'));

    // A shorter interval brings the next check forward; a new target is checked at once.
    $this->patch("/monitors/{$due->id}", ['target' => $due->target, 'interval_minutes' => 1, 'enabled' => true])->assertSessionHasNoErrors();
    expect($due->refresh()->next_check_at->utc()->format('H:i'))->toBe(now()->utc()->addMinute()->format('H:i'));
    $this->patch("/monitors/{$due->id}", ['target' => 'https://www.atlas-travel.dz', 'interval_minutes' => 5, 'enabled' => true])->assertSessionHasNoErrors();
    expect($due->refresh()->next_check_at)->toBeNull();
});

test('a DNS monitor moved to another address forgets the old records instead of crying "moved away"', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $email = reviewService($client, ServiceKind::Email);
    $monitor = Monitor::query()->where('service_id', $email->id)->where('kind', MonitorKind::DnsMx->value)->sole();
    $monitor->forceFill(['expected' => ['mx1.old-host.dz'], 'created_at' => now()->subDays(10)])->save();

    app()->instance(DnsResolver::class, new class implements DnsResolver
    {
        public function mx(string $host): array
        {
            return ['aspmx.l.google.com'];
        }

        public function a(string $host): array
        {
            return [];
        }
    });

    // The form sends the old records back unchanged.
    $this->patch("/monitors/{$monitor->id}", ['target' => 'atlas-travel.dz', 'expected' => 'mx1.old-host.dz', 'interval_minutes' => 60, 'enabled' => true])->assertSessionHasNoErrors();
    expect($monitor->refresh()->expected)->toBeNull();

    app(RunMonitor::class)->handle($monitor);
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Up)
        ->and($monitor->expected)->toBe(['aspmx.l.google.com'])
        ->and(ClientEvent::query()->where('type', ClientEventType::MonitorMovedAway->value)->count())->toBe(0);

    // Records typed by hand with the new address are kept.
    $this->patch("/monitors/{$monitor->id}", ['target' => 'mail.atlas-travel.dz', 'expected' => 'mx.atlas-travel.dz', 'interval_minutes' => 60, 'enabled' => true])->assertSessionHasNoErrors();
    expect($monitor->refresh()->expected)->toBe(['mx.atlas-travel.dz']);
});

test('a failed read of the RDAP server list is retried after a few minutes, not kept for a day', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = reviewService($client, ServiceKind::Domain);
    $monitor = Monitor::query()->where('service_id', $domain->id)->where('kind', MonitorKind::RdapExpiry->value)->sole();

    Http::fake([
        '*data.iana.org*' => Http::sequence()->push('busy', 503)->push(['services' => [[['com'], ['https://rdap.verisign.com/com/v1/']]]]),
        '*rdap.verisign.com*' => Http::response(['events' => [['eventAction' => 'expiration', 'eventDate' => '2027-05-01T12:00:00Z']]]),
    ]);

    app(RunMonitor::class)->handle($monitor);
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Warning)
        ->and($monitor->last_value['detail'] ?? '')->toContain('could not be read');

    reviewAt('2026-12-03 10:11');
    app(RunMonitor::class)->handle($monitor);
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Up)
        ->and($monitor->last_value['expires_on'])->toBe('2027-05-01');
});

test('a dismissed certificate deadline is not brought back by the monitor, a renewed certificate is new', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = reviewService($client, ServiceKind::Website, ['hostname' => 'atlas-travel.dz']);
    $monitor = Monitor::query()->where('service_id', $site->id)->where('kind', MonitorKind::Ssl->value)->sole();

    $certificates = new class implements CertificateReader
    {
        public string $validTo = '2026-12-17 11:59:59';

        public function read(string $host, int $port = 443): array
        {
            return ['valid_to' => CarbonImmutable::parse($this->validTo, 'UTC'), 'issuer' => 'R3', 'verified' => true];
        }
    };
    app()->instance(CertificateReader::class, $certificates);

    app(RunMonitor::class)->handle($monitor);
    $deadline = ServiceDeadline::query()->where('service_id', $site->id)->sole();
    $this->post("/deadlines/{$deadline->id}/dismiss", ['reason' => 'The host renews it'])->assertSessionHasNoErrors();

    app(RunMonitor::class)->handle($monitor);
    expect(ServiceDeadline::query()->where('service_id', $site->id)->pending()->count())->toBe(0);

    $certificates->validTo = '2027-03-17 11:59:59';
    app(RunMonitor::class)->handle($monitor);
    expect(ServiceDeadline::query()->where('service_id', $site->id)->pending()->sole()->due_on->toDateString())->toBe('2027-03-17');
});

test('an ended service closes its deadlines; dismissed ones are not asked for again until it comes back', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $domain = reviewService($client, ServiceKind::Domain, ['deadlines' => ['registry_expiry' => '2026-12-20']]);
    $hosting = reviewService($client, ServiceKind::Hosting, ['deadlines' => ['hosting_expiry' => '2027-04-01']]);

    // "The client renews it himself": not missing.
    $hostingDeadline = ServiceDeadline::query()->where('service_id', $hosting->id)->sole();
    $this->post("/deadlines/{$hostingDeadline->id}/dismiss", ['reason' => 'The client renews it himself'])->assertSessionHasNoErrors();
    $this->get('/deadlines?tab=missing')->assertInertia(fn (AssertableInertia $page) => $page->has('missing', 0));
    $this->get("/services/{$hosting->id}")->assertInertia(fn (AssertableInertia $page) => $page->where('deadlinePrompts', []));

    // The domain ends: its deadline closes, so it is never missed.
    $this->post("/services/{$domain->id}/status", ['transition' => 'end', 'end_reason' => 'not_renewed', 'reason' => 'The client left'])->assertSessionHasNoErrors();
    $registry = ServiceDeadline::query()->where('service_id', $domain->id)->sole();
    expect($registry->status)->toBe(DeadlineStatus::Closed);

    reviewAt('2026-12-22 02:00');
    $this->artisan('deadlines:refresh')->assertSuccessful();
    expect($registry->refresh()->status)->toBe(DeadlineStatus::Closed)
        ->and($owner->notifications()->where('type', 'deadline_missed')->count())->toBe(0);

    // Back live: the date is asked again, and given, it is a new deadline.
    $this->get("/services/{$domain->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('deadlinePrompts', [['kind' => 'registry_expiry', 'label' => DeadlineKind::RegistryExpiry->dateLabel()]]));
    $this->post("/services/{$domain->id}/status", ['transition' => 'reactivate', 'reason' => 'The client came back', 'deadlines' => ['registry_expiry' => '2027-12-20']])->assertSessionHasNoErrors();
    expect(ServiceDeadline::query()->where('service_id', $domain->id)->pending()->sole()->due_on->toDateString())->toBe('2027-12-20');
});

test('the dates typed into the replace form reach the new service', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $old = reviewService($client, ServiceKind::Domain, ['deadlines' => ['registry_expiry' => '2027-01-10']]);
    $type = ServiceType::query()->where('kind', ServiceKind::Domain->value)->where('active', true)->orderBy('position')->firstOrFail();

    $this->post("/services/{$old->id}/replace", [
        'service_type_id' => $type->id,
        'status' => 'active',
        'hostname' => 'atlas-travel.net',
        'deadlines' => ['registry_expiry' => '2027-03-01'],
    ])->assertSessionHasNoErrors();

    $successor = Service::query()->latest('id')->firstOrFail();
    expect(ServiceDeadline::query()->where('service_id', $successor->id)->sole()->due_on->toDateString())->toBe('2027-03-01')
        ->and(ServiceDeadline::query()->where('service_id', $old->id)->sole()->status)->toBe(DeadlineStatus::Closed);
});

test('handling a membership always handles the one clicked, even on an app no longer live', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $details = ['apple_team_owner' => 'us', 'apple_team_id' => 'ABCDE12345'];
    $live = reviewService($client, ServiceKind::IosApp, ['hostname' => null, 'identifier' => 'dz.atlas.one', 'details' => $details, 'deadlines' => ['store_membership' => '2027-03-15']]);
    $gone = reviewService($client, ServiceKind::IosApp, ['hostname' => null, 'identifier' => 'dz.atlas.two', 'details' => $details]);
    $gone->forceFill(['status' => ServiceStatus::Ended])->save();
    $clicked = ServiceDeadline::query()->where('service_id', $gone->id)->sole();

    app(HandleDeadline::class)->handle($owner, $clicked, '2028-03-15', null);

    expect($clicked->refresh()->status)->toBe(DeadlineStatus::Handled)
        ->and(ServiceDeadline::query()->where('service_id', $live->id)->pending()->sole()->due_on->toDateString())->toBe('2028-03-15');
});

test('a deadline moved to a new date is announced and reported missed again', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $hosting = reviewService($client, ServiceKind::Hosting, ['deadlines' => ['hosting_expiry' => '2026-12-20']]);
    $deadline = ServiceDeadline::query()->where('service_id', $hosting->id)->sole();

    reviewAt('2026-12-21 02:00');
    $this->artisan('deadlines:refresh')->assertSuccessful();
    expect($deadline->refresh()->status)->toBe(DeadlineStatus::Missed);

    // The real date was later: corrected, it is open again and told about as it nears.
    $this->patch("/deadlines/{$deadline->id}", ['due_on' => '2026-12-26', 'label' => $deadline->label])->assertSessionHasNoErrors();
    $this->artisan('deadlines:refresh')->assertSuccessful();
    expect($owner->notifications()->where('type', 'deadline_soon')->count())->toBe(1);

    reviewAt('2026-12-27 02:00');
    $this->artisan('deadlines:refresh')->assertSuccessful();
    expect($owner->notifications()->where('type', 'deadline_missed')->count())->toBe(2)
        ->and(ClientEvent::query()->where('type', ClientEventType::DeadlineMissed->value)->count())->toBe(2);
});

test('a new Play date keeps each open deadline in its own year', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $android = reviewService($client, ServiceKind::AndroidApp, ['hostname' => null, 'identifier' => 'dz.atlas.app']);
    $deadline = ServiceDeadline::query()->where('service_id', $android->id)->sole();

    // September 2026: this year's date was handled, the open one is for 2027.
    reviewAt('2026-09-15 10:00');
    expect($deadline->due_on->toDateString())->toBe('2027-08-31');

    Setting::put(Setting::STORE_TARGET_API_DATE, '11-01');
    app(MoveTargetApiDeadlines::class)->handle();
    expect($deadline->refresh()->due_on->toDateString())->toBe('2027-11-01');

    // A date already past in the deadline's year moves to the next.
    Setting::put(Setting::STORE_TARGET_API_DATE, '03-01');
    $deadline->update(['due_on' => '2026-11-01']);
    app(MoveTargetApiDeadlines::class)->handle();
    expect($deadline->refresh()->due_on->toDateString())->toBe('2027-03-01');
});

test('a killed monitors run holds its lock for minutes, not a day', function () {
    $events = collect(app(Schedule::class)->events());
    $lock = fn (string $command): ?int => $events->first(fn ($event): bool => str_contains((string) $event->command, $command))?->expiresAt;

    expect($lock('monitors:run'))->toBe(5)
        ->and($lock('deadlines:refresh'))->toBe(60)
        ->and($lock('notifications:digest'))->toBe(60);
});
