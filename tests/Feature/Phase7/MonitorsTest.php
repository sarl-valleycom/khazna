<?php

use App\Actions\Monitors\RunDueMonitors;
use App\Actions\Monitors\RunMonitor;
use App\Enums\ClientEventType;
use App\Enums\DeadlineKind;
use App\Enums\DeadlineSource;
use App\Enums\MonitorKind;
use App\Enums\MonitorStatus;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Monitor;
use App\Models\MonitorResult;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Models\ServiceType;
use App\Models\User;
use App\Support\Monitors\AddressResolver;
use App\Support\Monitors\BlockedHost;
use App\Support\Monitors\CertificateReader;
use App\Support\Monitors\DnsResolver;
use App\Support\Monitors\Probe;
use App\Support\Monitors\PublicHost;
use App\Support\Monitors\StreamCertificateReader;
use App\Support\Today\MonitorRows;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 10:00:00', 'Africa/Algiers'));
    Http::preventStrayRequests();
    fakeAddresses();
});

/**
 * Names resolve without the network: to a public address, unless listed.
 *
 * @param  array<string, list<string>>  $addresses
 */
/** A new fake for each step: Http::fake() adds stubs and the first match wins, so an earlier catch-all would answer instead. */
function freshHttp(array $stubs): void
{
    Http::swap(new HttpFactory(app('events')));
    Http::fake($stubs);
}

function fakeAddresses(array $addresses = []): void
{
    app()->instance(AddressResolver::class, new class($addresses) implements AddressResolver
    {
        /** @param array<string, list<string>> $addresses */
        public function __construct(private readonly array $addresses) {}

        public function addresses(string $host): array
        {
            return $this->addresses[$host] ?? ['93.184.216.34'];
        }
    });
}

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function monitorService(Client $client, ServiceKind $kind, array $overrides = []): Service
{
    $type = ServiceType::query()->where('kind', $kind->value)->where('active', true)->orderBy('position')->firstOrFail();

    test()->post("/clients/{$client->id}/services", [
        'service_type_id' => $type->id,
        'status' => 'active',
        'hostname' => 'atlas-travel.dz',
        ...$overrides,
    ])->assertSessionHasNoErrors();

    return Service::query()->latest('id')->firstOrFail();
}

/** Past the quiet first week, so it notifies (MON-07). */
function monitorOf(Service $service, MonitorKind $kind, int $ageDays = 10): Monitor
{
    $monitor = Monitor::query()->where('service_id', $service->id)->where('kind', $kind->value)->sole();
    $monitor->forceFill(['created_at' => now()->subDays($ageDays)])->save();

    return $monitor->refresh();
}

/** @return list<string> */
function monitorEvents(Service $service): array
{
    return ClientEvent::query()->where('service_id', $service->id)->where('type', 'like', 'monitor.%')->orderBy('id')->pluck('type')
        ->map(fn ($type): string => $type instanceof ClientEventType ? $type->value : (string) $type)->all();
}

test('going live gives a service the checks of its kind', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();

    $site = monitorService($client, ServiceKind::Website, ['details' => ['url' => 'https://www.atlas-travel.dz/']]);
    $email = monitorService($client, ServiceKind::Email);
    $domain = monitorService($client, ServiceKind::Domain, ['hostname' => 'atlas-travel.com']);
    $dz = monitorService($client, ServiceKind::Domain);
    $pending = monitorService($client, ServiceKind::Hosting, ['status' => 'pending']);

    $kinds = fn (Service $service): array => Monitor::query()->where('service_id', $service->id)->orderBy('id')->get()
        ->map(fn (Monitor $monitor): string => $monitor->kind->value.' '.$monitor->target)->all();

    expect($kinds($site))->toBe(['http https://www.atlas-travel.dz/', 'ssl www.atlas-travel.dz'])
        ->and($kinds($email))->toBe(['dns_mx atlas-travel.dz'])
        ->and($kinds($domain))->toBe(['dns_a atlas-travel.com', 'rdap_expiry atlas-travel.com'])
        // No public expiry source for .dz yet.
        ->and($kinds($dz))->toBe(['dns_a atlas-travel.dz'])
        ->and($kinds($pending))->toBe([]);
});

test('scenario 5: two failures in a row make a website down, one event and one notification; one success brings it back', function () {
    $this->actingAsRole(Role::Owner);
    $tech = User::factory()->create(['role' => Role::Technical]);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $site->update(['assigned_to' => $tech->id]);
    $monitor = monitorOf($site, MonitorKind::Http);

    Http::fake(['*atlas-travel.dz*' => Http::sequence()->push('error', 500)->push('error', 500)->push('error', 500)->push('ok', 200)]);
    $run = app(RunMonitor::class);

    $run->handle($monitor);
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Unknown)
        ->and($monitor->consecutive_failures)->toBe(1)
        ->and(monitorEvents($site))->toBe([]);

    $run->handle($monitor);
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Down)
        ->and(monitorEvents($site))->toBe(['monitor.down'])
        ->and($tech->notifications()->where('type', 'monitor')->count())->toBe(1);

    // Still down: no new event, no new notification.
    $run->handle($monitor);
    expect(monitorEvents($site))->toBe(['monitor.down'])
        ->and($tech->notifications()->where('type', 'monitor')->count())->toBe(1);

    $run->handle($monitor);
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Up)
        ->and($monitor->consecutive_failures)->toBe(0)
        ->and(monitorEvents($site))->toBe(['monitor.down', 'monitor.recovered'])
        ->and(MonitorResult::query()->where('monitor_id', $monitor->id)->count())->toBe(4);

    // Every request goes out under a generic name.
    Http::assertSent(fn (Request $request): bool => $request->header('User-Agent') === [Probe::USER_AGENT]);
    expect(ClientEvent::query()->where('type', ClientEventType::MonitorDown->value)->sole()->summary)->toContain('HTTP 500');
});

test('a monitor in its first week stays quiet: events are written, nobody is notified (MON-07)', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $monitor = monitorOf($site, MonitorKind::Http, ageDays: 2);

    Http::fake(['*atlas-travel.dz*' => Http::response('error', 503)]);
    app(RunMonitor::class)->handle($monitor);
    app(RunMonitor::class)->handle($monitor);

    expect($monitor->refresh()->status)->toBe(MonitorStatus::Down)
        ->and(monitorEvents($site))->toBe(['monitor.down'])
        ->and(User::query()->firstOrFail()->notifications()->count())->toBe(0);
});

test('scenario 6: MX records that no longer match are a key moment and the owner is told', function () {
    $this->actingAsRole(Role::Owner);
    $owner = User::query()->firstOrFail();
    $client = Client::factory()->create();
    $email = monitorService($client, ServiceKind::Email);
    $monitor = monitorOf($email, MonitorKind::DnsMx);

    $dns = new class implements DnsResolver
    {
        /** @var list<string> */
        public array $mx = ['mx1.valleycom.dz.', 'MX2.valleycom.dz'];

        public function mx(string $host): array
        {
            return $this->mx;
        }

        public function a(string $host): array
        {
            return [];
        }
    };
    app()->instance(DnsResolver::class, $dns);

    // The first answer is what is expected from then on.
    app(RunMonitor::class)->handle($monitor);
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Up)
        ->and($monitor->expected)->toBe(['mx1.valleycom.dz', 'mx2.valleycom.dz']);

    $dns->mx = ['aspmx.l.google.com', 'alt1.aspmx.l.google.com'];
    app(RunMonitor::class)->handle($monitor);

    $event = ClientEvent::query()->where('type', ClientEventType::MonitorMovedAway->value)->sole();
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Warning)
        ->and($event->importance)->toBe(3)
        ->and($event->summary)->toContain('aspmx.l.google.com')
        ->and($owner->notifications()->where('type', 'monitor')->count())->toBe(1);

    // Still elsewhere the next hour: nothing new.
    app(RunMonitor::class)->handle($monitor);
    expect(ClientEvent::query()->where('type', ClientEventType::MonitorMovedAway->value)->count())->toBe(1);
});

test('scenario 7: a certificate expiring in 14 days is a warning, and its expiry becomes a deadline', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $monitor = monitorOf($site, MonitorKind::Ssl);

    $certificates = new class implements CertificateReader
    {
        public string $validTo = '2026-12-17 11:59:59';

        public function read(string $host, int $port = 443): array
        {
            return ['valid_to' => CarbonImmutable::parse($this->validTo, 'UTC'), 'issuer' => "Let's Encrypt", 'verified' => true];
        }
    };
    app()->instance(CertificateReader::class, $certificates);

    app(RunMonitor::class)->handle($monitor);

    $deadline = ServiceDeadline::query()->where('service_id', $site->id)->sole();
    expect($monitor->refresh()->status)->toBe(MonitorStatus::Warning)
        ->and($monitor->last_value['days_left'])->toBe(14)
        ->and($deadline->kind)->toBe(DeadlineKind::SslExpiry)
        ->and($deadline->source)->toBe(DeadlineSource::Monitor)
        ->and($deadline->due_on->toDateString())->toBe('2026-12-17');

    // Renewed: the old deadline is done and the new date is the next one.
    $certificates->validTo = '2027-03-17 11:59:59';
    app(RunMonitor::class)->handle($monitor);

    expect($monitor->refresh()->status)->toBe(MonitorStatus::Up)
        ->and(ServiceDeadline::query()->where('service_id', $site->id)->pending()->sole()->due_on->toDateString())->toBe('2027-03-17')
        ->and($deadline->refresh()->status->value)->toBe('handled');
});

test('the dispatcher runs at most its limit, one per host, only when the interval has passed', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $first = monitorService($client, ServiceKind::Website, ['hostname' => 'one.dz']);
    $second = monitorService($client, ServiceKind::Website, ['hostname' => 'two.dz']);
    Monitor::query()->where('kind', MonitorKind::Ssl->value)->update(['enabled' => false]);

    Http::fake(['*' => Http::response('ok', 200)]);

    expect(app(RunDueMonitors::class)->handle())->toBe(2);
    // Checked a moment ago: nothing to do until 5 minutes have passed.
    expect(app(RunDueMonitors::class)->handle())->toBe(0);

    CarbonImmutable::setTestNow(now()->addMinutes(6));
    expect(app(RunDueMonitors::class)->handle(max: 1))->toBe(1);

    // An ended service is not checked any more.
    $this->post("/services/{$second->id}/status", ['transition' => 'end', 'end_reason' => 'canceled_by_client'])->assertSessionHasNoErrors();
    CarbonImmutable::setTestNow(now()->addMinutes(10));
    expect(app(RunDueMonitors::class)->handle())->toBe(1)
        ->and(Monitor::query()->where('service_id', $first->id)->where('kind', 'http')->sole()->status)->toBe(MonitorStatus::Up);
});

test('the monitors tab shows the last 7 days and the 30-day uptime, and old results are pruned', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $monitor = monitorOf($site, MonitorKind::Http);

    foreach ([['2026-12-02 10:00', 'up'], ['2026-12-02 10:05', 'down'], ['2026-12-03 09:00', 'up'], ['2026-12-03 09:05', 'up'], ['2026-08-01 10:00', 'up']] as [$at, $status]) {
        MonitorResult::query()->create(['monitor_id' => $monitor->id, 'checked_at' => CarbonImmutable::parse($at, 'UTC'), 'status' => $status, 'value' => []]);
    }

    $this->get("/services/{$site->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('monitors.0.id', $monitor->id)
        ->where('monitors.0.uptime30', 75)
        ->where('monitors.0.days.5', ['date' => '2026-12-02', 'up' => 1, 'total' => 2])
        ->where('monitors.0.days.6', ['date' => '2026-12-03', 'up' => 2, 'total' => 2]));

    $this->artisan('monitors:prune')->assertSuccessful();
    expect(MonitorResult::query()->where('monitor_id', $monitor->id)->count())->toBe(4);

    // Edited: a new address starts over, and a technician may edit while finance may not.
    $this->actingAsRole(Role::Finance);
    $this->patch("/monitors/{$monitor->id}", ['target' => 'https://new.atlas-travel.dz', 'interval_minutes' => 15, 'enabled' => true])->assertForbidden();
    $this->actingAsRole(Role::Technical);
    $this->patch("/monitors/{$monitor->id}", ['target' => 'https://new.atlas-travel.dz', 'interval_minutes' => 15, 'enabled' => false])->assertSessionHasNoErrors();

    expect($monitor->refresh()->target)->toBe('https://new.atlas-travel.dz')
        ->and($monitor->enabled)->toBeFalse()
        ->and($monitor->status)->toBe(MonitorStatus::Unknown);
});

test('a monitor target inside our own network is refused when it is saved', function () {
    $this->actingAsRole(Role::Technical);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $http = monitorOf($site, MonitorKind::Http);
    $ssl = monitorOf($site, MonitorKind::Ssl);
    fakeAddresses(['intranet.atlas-travel.dz' => ['10.0.0.5'], 'mixed.atlas-travel.dz' => ['93.184.216.34', 'fd00:ec2::254']]);

    $save = fn (Monitor $monitor, string $target) => $this->patch("/monitors/{$monitor->id}", ['target' => $target, 'interval_minutes' => 5, 'enabled' => true]);

    foreach ([
        'http://127.0.0.1/',
        'http://localhost:8080/admin',
        'http://169.254.169.254/latest/meta-data/',
        'http://[::1]/',
        'http://[::ffff:192.168.1.1]/',
        'http://2130706433/',
        'http://0x7f.1/',
        'https://intranet.atlas-travel.dz/',
        'https://mixed.atlas-travel.dz/',
    ] as $target) {
        $save($http, $target)->assertSessionHasErrors(['target' => 'Monitors only check public addresses: this one is private or local.']);
    }

    $save($ssl, '192.168.1.1')->assertSessionHasErrors('target');
    $save($http, 'file:///etc/passwd')->assertSessionHasErrors(['target' => 'Enter a web address starting with https:// or http://.']);
    expect($http->refresh()->target)->toBe('https://atlas-travel.dz');

    // A public address, or a name not found yet (a new site), is fine.
    fakeAddresses(['new.atlas-travel.dz' => []]);
    $save($http, 'https://www.atlas-travel.dz/')->assertSessionHasNoErrors();
    $save($http, 'https://new.atlas-travel.dz/')->assertSessionHasNoErrors();
    expect($http->refresh()->target)->toBe('https://new.atlas-travel.dz/');
});

test('the checks refuse a private address before connecting, and a redirect into our network is not followed', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $http = monitorOf($site, MonitorKind::Http);
    $ssl = monitorOf($site, MonitorKind::Ssl);
    Http::fake(['*' => Http::response('ok', 200)]);

    // The name now points inside the network (set before the guard, or moved since).
    fakeAddresses(['atlas-travel.dz' => ['192.168.1.10']]);
    app(RunMonitor::class)->handle($http);
    app(RunMonitor::class)->handle($ssl);

    Http::assertNothingSent();
    expect($http->refresh()->last_value['detail'])->toStartWith('Not a public address')
        ->and($ssl->refresh()->last_value['detail'])->toStartWith('Not a public address');
    expect(fn () => app(StreamCertificateReader::class)->read('localhost'))->toThrow(BlockedHost::class);

    // A public site that sends the check to the cloud metadata address: only the first hop goes out.
    fakeAddresses();
    freshHttp([
        'https://atlas-travel.dz*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
        '*' => Http::response('secret', 200),
    ]);
    app(RunMonitor::class)->handle($http);

    Http::assertSentCount(1);
    expect($http->refresh()->last_value['detail'])->toStartWith('Not a public address');

    // A redirect to a public page is followed, each hop checked, at most 3 of them.
    freshHttp([
        // The first matching stub answers, so the specific pages come before the wildcard.
        'https://atlas-travel.dz/home' => Http::response('', 301, ['Location' => 'https://www.atlas-travel.dz/']),
        'https://www.atlas-travel.dz/' => Http::response('ok', 200),
        'https://atlas-travel.dz*' => Http::response('', 301, ['Location' => '/home']),
    ]);
    app(RunMonitor::class)->handle($http);
    expect($http->refresh()->last_value)->toBe(['code' => 200]);

    freshHttp(['*' => Http::response('', 302, ['Location' => 'https://www.atlas-travel.dz/again'])]);
    app(RunMonitor::class)->handle($http);
    Http::assertSentCount(4);
    expect($http->refresh()->last_value['detail'])->toBe('Too many redirects');
});

test('an internationalized host is looked up and asked for by its xn-- name', function () {
    $this->actingAsRole(Role::Owner);
    $http = monitorOf(monitorService(Client::factory()->create(), ServiceKind::Website), MonitorKind::Http);
    $http->update(['target' => 'https://Café.example/menu']);
    // The system resolver knows only the xn-- form: the unicode one is not found.
    fakeAddresses(['café.example' => [], 'xn--caf-dma.example' => ['93.184.216.34']]);
    freshHttp(['*' => Http::response('ok', 200)]);

    app(RunMonitor::class)->handle($http);

    expect($http->refresh()->last_value)->toBe(['code' => 200])
        ->and(PublicHost::ascii('مثال.dz.'))->toBe('xn--mgbh0fb.dz')
        ->and(PublicHost::ascii('[2a00:1450::1]'))->toBe('2a00:1450::1');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://xn--caf-dma.example/menu');
});

test('a monitor saved with a private target before the rule can still be paused', function () {
    $this->actingAsRole(Role::Owner);
    $monitor = monitorOf(monitorService(Client::factory()->create(), ServiceKind::Website), MonitorKind::Http);
    $monitor->update(['target' => 'http://192.168.1.10']);

    $this->patch("/monitors/{$monitor->id}", ['target' => 'http://192.168.1.10', 'interval_minutes' => 60, 'enabled' => false])
        ->assertSessionHasNoErrors();
    expect($monitor->refresh()->enabled)->toBeFalse();

    // A new private target is still refused.
    $this->patch("/monitors/{$monitor->id}", ['target' => 'http://10.0.0.5', 'interval_minutes' => 60, 'enabled' => true])
        ->assertSessionHasErrors('target');
});

test('the public address rule', function (string $address, bool $public) {
    expect(PublicHost::isPublic($address))->toBe($public);
})->with([
    ['93.184.216.34', true],
    ['2606:2800:220:1:248:1893:25c8:1946', true],
    ['127.0.0.1', false],
    ['10.1.2.3', false],
    ['172.16.0.1', false],
    ['172.31.255.255', false],
    ['172.32.0.1', true],
    ['192.168.0.1', false],
    ['169.254.169.254', false],
    ['100.100.100.200', false],
    ['0.0.0.0', false],
    ['255.255.255.255', false],
    ['::1', false],
    ['::', false],
    ['::ffff:127.0.0.1', false],
    ['64:ff9b::a9fe:a9fe', false],
    ['fd00:ec2::254', false],
    ['fe80::1', false],
    ['not an address', false],
]);

test('a failed check says what went wrong in plain words', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $monitor = monitorOf($site, MonitorKind::Http);

    expect(Probe::reason('cURL error 28: Connection timed out after 10001 milliseconds (see https://curl.se/libcurl/c/libcurl-errors.html) for https://atlas-travel.dz'))->toBe('No answer within 10 seconds')
        ->and(Probe::reason('cURL error 6: Could not resolve host: atlas-travel.dz'))->toBe('Name not found')
        ->and(Probe::reason('cURL error 7: Failed to connect to atlas-travel.dz port 443'))->toBe('Could not connect')
        ->and(Probe::reason('cURL error 60: SSL certificate problem: certificate has expired'))->toBe('Certificate problem')
        ->and(Probe::reason('cURL error 35: OpenSSL SSL_connect: SSL_ERROR_SYSCALL'))->toBe('Certificate problem')
        ->and(Probe::reason('Something odd'))->toBe('Could not connect');

    Http::fake(['*' => Http::failedConnection('cURL error 28: Connection timed out after 10001 milliseconds (see https://curl.se/libcurl/c/libcurl-errors.html) for https://atlas-travel.dz')]);
    app(RunMonitor::class)->handle($monitor);
    app(RunMonitor::class)->handle($monitor);

    expect($monitor->refresh()->status)->toBe(MonitorStatus::Down)
        ->and($monitor->last_value['detail'])->toBe('No answer within 10 seconds')
        ->and(ClientEvent::query()->where('type', ClientEventType::MonitorDown->value)->sole()->payload['detail'])->toBe('No answer within 10 seconds');

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.monitors.rows.0.detail', 'No answer within 10 seconds'));

    // A detail kept from before reads the same way.
    $monitor->forceFill(['last_value' => ['detail' => 'No answer: cURL error 6: Could not resolve host: atlas-travel.dz (see https://curl.se/libcurl/c/libcurl-errors.html) for htt…']])->save();
    expect(MonitorRows::row($monitor->refresh())['detail'])->toBe('Name not found');
});

test('an ended service\'s monitors are no longer checked, edited or added', function () {
    $this->actingAsRole(Role::Technical);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $monitor = monitorOf($site, MonitorKind::Http);
    $this->post("/services/{$site->id}/status", ['transition' => 'end', 'end_reason' => 'canceled_by_client'])->assertSessionHasNoErrors();
    Http::fake();

    $this->post("/monitors/{$monitor->id}/check")->assertSessionHas('error', 'This service has ended: its monitors are no longer checked.');
    $this->patch("/monitors/{$monitor->id}", ['target' => 'https://www.atlas-travel.dz', 'interval_minutes' => 5, 'enabled' => true])
        ->assertSessionHasErrors(['target' => 'This service has ended: its monitors are no longer checked.']);
    $monitor->delete();
    $this->post("/services/{$site->id}/monitors")->assertSessionHas('error', 'This service has ended: its monitors are no longer checked.');

    Http::assertNothingSent();
    expect(MonitorResult::query()->count())->toBe(0)
        ->and(Monitor::query()->where('service_id', $site->id)->count())->toBe(1);

    $this->get("/services/{$site->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('monitors.0.canManage', false)
        ->where('canAddMonitors', false));
});

test('disabled monitors are listed last on the monitors page, with their own tab', function () {
    $this->actingAsRole(Role::Owner);
    $client = Client::factory()->create();
    $site = monitorService($client, ServiceKind::Website);
    $http = monitorOf($site, MonitorKind::Http);
    $ssl = monitorOf($site, MonitorKind::Ssl);
    $ssl->forceFill(['enabled' => false, 'status' => MonitorStatus::Down])->save();

    $this->get('/monitors')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('monitors', 2)
        ->where('monitors.0.id', $http->id)
        ->where('monitors.1.id', $ssl->id)
        ->where('monitors.1.enabled', false)
        ->where('counts.disabled', 1)
        // The status tabs count what runs.
        ->where('counts.down', 0));

    $this->get('/monitors?tab=disabled')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('status', 'disabled')
        ->has('monitors', 1)
        ->where('monitors.0.id', $ssl->id));
    $this->get('/monitors?tab=down')->assertInertia(fn (AssertableInertia $page) => $page->has('monitors', 0));
});
