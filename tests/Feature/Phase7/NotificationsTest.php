<?php

use App\Actions\Dues\GenerateDues;
use App\Actions\Monitors\RunMonitor;
use App\Enums\MonitorKind;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Enums\ServiceKind;
use App\Mail\DailyDigest;
use App\Models\Client;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Monitor;
use App\Models\Service;
use App\Models\ServiceType;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 07:30:00', 'Africa/Algiers'));
    Http::preventStrayRequests();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function notifyService(Client $client, ServiceKind $kind, array $overrides = []): Service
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

/** Sends one notification of a type to a person, as the jobs do. */
function notifyOne(User $user, NotificationType $type, string $key, string $title = 'Something happened'): int
{
    return app(Notifier::class)->send([$user], $type, $key, '/services', $title, 'Detail', 'Detail with 1 000 DA');
}

test('scenario 8: a technician\'s digest lists deadlines and monitors and contains no amount', function () {
    Mail::fake();
    $owner = $this->actingAsRole(Role::Owner);
    $tech = User::factory()->create(['role' => Role::Technical]);
    $client = Client::factory()->create(['name' => 'Atlas Travel']);

    // A hosting plan the technician answers for: it expires in 6 days and its yearly bill
    // fell due 5 days ago, unpaid.
    $hosting = notifyService($client, ServiceKind::Hosting, [
        'deadlines' => ['hosting_expiry' => '2026-12-09'],
        'since' => '2026-11-28',
        'billing' => ['mode' => 'new', 'cycle' => 'yearly', 'starts_on' => '2026-11-28', 'quantity' => 1, 'unit_amount_cents' => 4_567_800],
    ]);
    $hosting->update(['assigned_to' => $tech->id]);
    $contract = Contract::query()->findOrFail(ContractItem::query()->where('service_id', $hosting->id)->sole()->contract_id);
    app(GenerateDues::class)->ensurePeriod($contract, CarbonImmutable::parse('2026-11-28', 'Africa/Algiers'));
    $amount = Money::fromCents(4_567_800, 'DZD', (string) Setting::current(Setting::CURRENCY_LABEL, (string) config('khazna.currency_symbol')))->format();

    // Its website check fails twice: down.
    $monitor = Monitor::query()->where('service_id', $hosting->id)->where('kind', MonitorKind::Http->value)->sole();
    $monitor->forceFill(['created_at' => now()->subDays(10)])->save();
    Http::fake(['*atlas-travel.dz*' => Http::response('error', 500)]);
    app(RunMonitor::class)->handle($monitor->refresh());
    app(RunMonitor::class)->handle($monitor->refresh());

    $this->artisan('deadlines:refresh')->assertSuccessful();
    $this->artisan('notifications:digest')->assertSuccessful();

    Mail::assertSent(DailyDigest::class, 2);

    $digestOf = function (User $user): string {
        $mail = null;
        Mail::assertSent(DailyDigest::class, function (DailyDigest $sent) use ($user, &$mail): bool {
            if ($sent->hasTo($user->email)) {
                $mail = $sent;

                return true;
            }

            return false;
        });

        return $mail->render();
    };

    $techDigest = $digestOf($tech);
    expect($techDigest)->toContain('Deadlines coming up')
        ->toContain('Hosting expiry')
        ->toContain('Monitors')
        ->toContain('is down')
        ->not->toContain('Overdue dues')
        ->not->toContain($amount)
        ->not->toContain('45 678')
        ->not->toContain('45,678');

    // The owner's digest has the overdue due, with its amount: the technician's has none
    // because it was built for them, not because amounts never appear.
    expect($digestOf($owner))->toContain('Overdue dues')->toContain('Monitors');
    expect($owner->notifications()->where('type', 'due_overdue')->sole()->data['body'])->toContain($amount);

    // Sent only when there is something new: a second run the same morning sends nothing.
    $this->artisan('notifications:digest')->assertSuccessful();
    Mail::assertSent(DailyDigest::class, 2);
});

test('the bell lists the latest notifications, and one or all can be marked read (NTF-01)', function () {
    $user = $this->actingAsRole(Role::Technical);
    notifyOne($user, NotificationType::Monitor, 'k:1', 'Site down');
    CarbonImmutable::setTestNow(now()->addMinute());
    notifyOne($user, NotificationType::DeadlineSoon, 'k:2', 'Domain expires');
    CarbonImmutable::setTestNow(now()->addMinute());
    notifyOne($user, NotificationType::DeadlineMissed, 'k:3', 'Hosting missed');

    // The same key never notifies twice.
    expect(notifyOne($user, NotificationType::Monitor, 'k:1'))->toBe(0);

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('counts.notifications', 3));

    $list = $this->getJson('/notifications')->assertOk()->json();
    expect($list['unread'])->toBe(3)
        ->and(array_column($list['items'], 'title'))->toBe(['Hosting missed', 'Domain expires', 'Site down'])
        ->and($list['items'][0]['typeLabel'])->toBe('Missed deadlines')
        ->and($list['items'][0]['body'])->toBe('Detail');

    $this->postJson("/notifications/{$list['items'][0]['id']}/read")->assertOk();
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('counts.notifications', 2));

    // Someone else's notification cannot be marked.
    $other = User::factory()->create(['role' => Role::Technical]);
    notifyOne($other, NotificationType::Monitor, 'k:9');
    $this->postJson('/notifications/'.$other->notifications()->sole()->id.'/read')->assertOk();
    expect($other->unreadNotifications()->count())->toBe(1);

    $this->postJson('/notifications/read-all')->assertOk();
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('counts.notifications', 0));
    expect($other->unreadNotifications()->count())->toBe(1);
});

test('each person chooses per type: in the bell, in the digest; a type they may not receive is never offered (NTF-03)', function () {
    $tech = $this->actingAsRole(Role::Technical);

    $this->get('/settings/notifications')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('settings/Notifications')
        ->where('types', fn ($types): bool => collect($types)->pluck('value')->sort()->values()->all() === ['deadline_missed', 'deadline_soon', 'follow_up', 'monitor', 'service_resume'])
        ->where('types.0.inApp', true));

    $this->patch('/settings/notifications', ['preferences' => [
        'monitor' => ['in_app' => false, 'digest' => true],
        'deadline_soon' => ['in_app' => false, 'digest' => false],
        // Not theirs to receive: ignored.
        'due_overdue' => ['in_app' => true, 'digest' => true],
    ]])->assertRedirect('/settings/notifications');

    $this->patch('/settings/notifications', ['preferences' => ['salary' => ['in_app' => true, 'digest' => true]]])->assertSessionHasErrors('preferences');

    $tech->refresh();
    expect($tech->notification_preferences)->toEqual([
        'monitor' => ['in_app' => false, 'digest' => true],
        'deadline_soon' => ['in_app' => false, 'digest' => false],
    ]);

    // Off in both places: not even stored. Off in the bell only: stored for the digest, hidden from the bell.
    expect(notifyOne($tech, NotificationType::DeadlineSoon, 'p:1'))->toBe(0)
        ->and(notifyOne($tech, NotificationType::Monitor, 'p:2'))->toBe(1)
        ->and(notifyOne($tech, NotificationType::DeadlineMissed, 'p:3'))->toBe(1)
        ->and(notifyOne($tech, NotificationType::DueOverdue, 'p:4'))->toBe(0);

    expect($this->getJson('/notifications')->json('unread'))->toBe(1);
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('counts.notifications', 1));

    Mail::fake();
    $this->artisan('notifications:digest')->assertSuccessful();
    Mail::assertSent(DailyDigest::class, fn (DailyDigest $mail): bool => $mail->hasTo($tech->email)
        && collect($mail->sections)->pluck('title')->all() === ['Missed deadlines', 'Monitors']);
});

test('a person with billing sees amounts in a notification, someone without does not (NTF-05)', function () {
    $finance = User::factory()->create(['role' => Role::Finance]);
    $tech = User::factory()->create(['role' => Role::Technical]);

    app(Notifier::class)->send([$finance, $tech], NotificationType::DeadlineMissed, 'n:1', '/services', 'Domain missed', 'No amount here', 'Paid 1 000 DA');

    expect($finance->notifications()->sole()->data['body'])->toBe('Paid 1 000 DA')
        ->and($tech->notifications()->sole()->data['body'])->toBe('No amount here');
});
