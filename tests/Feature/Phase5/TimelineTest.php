<?php

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ActorType;
use App\Enums\ClientEventType;
use App\Enums\ClientLifecycle;
use App\Enums\Cycle;
use App\Enums\DueStatus;
use App\Enums\EventAudience;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Activity;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Office;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(fn () => CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Algiers')));
afterEach(fn () => CarbonImmutable::setTestNow());

/** @return list<string> */
function eventTypes(Client $client): array
{
    return ClientEvent::query()->where('client_id', $client->id)->orderBy('id')->pluck('type')->map(fn ($type) => $type->value)->all();
}

test('the writer refuses payload keys that could hold a secret, at any depth', function () {
    $client = Client::factory()->create();

    DB::transaction(function () use ($client) {
        expect(fn () => app(TimelineWriter::class)->record(ClientEventType::NoteAdded, $client, null, ['excerpt' => 'ok', 'details' => ['api_key' => 'x']]))
            ->toThrow(InvalidArgumentException::class)
            ->and(fn () => app(TimelineWriter::class)->record(ClientEventType::NoteAdded, $client, null, ['password' => 'x']))
            ->toThrow(InvalidArgumentException::class);
    });
});

test('events are never edited or deleted, only pinned or redacted', function () {
    $client = Client::factory()->create();
    $event = DB::transaction(fn () => app(TimelineWriter::class)->record(ClientEventType::NoteAdded, $client, null, ['excerpt' => 'Hello']));

    expect(fn () => $event->update(['occurred_at' => now()->subYear()]))->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class);

    $event->fresh()->update(['pinned' => true]);
    expect($event->fresh()->pinned)->toBeTrue()
        ->and(ClientEvent::query()->count())->toBe(1);
});

test('a dedupe key makes a second write a no-op, and quietly() writes nothing', function () {
    $client = Client::factory()->create();
    $writer = app(TimelineWriter::class);

    DB::transaction(function () use ($writer, $client) {
        $writer->record(ClientEventType::NoteAdded, $client, null, ['excerpt' => 'a'], dedupeKey: 'k:1');
        $writer->record(ClientEventType::NoteAdded, $client, null, ['excerpt' => 'b'], dedupeKey: 'k:1');
        $writer->quietly(fn () => $writer->record(ClientEventType::NoteAdded, $client, null, ['excerpt' => 'c']));
    });

    expect(ClientEvent::query()->pluck('summary')->all())->toBe(['Note: a']);
});

test('the actions that change a client relationship each write their event', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $office = Office::factory()->create();
    $account = Account::factory()->forOffice($office)->create(['opening_date' => '2026-01-01']);

    $this->post('/clients', ['name' => 'Acme'])->assertSessionHasNoErrors();
    $client = Client::query()->sole();

    $this->post('/contracts', [
        'type' => 'saas_renewal', 'client_id' => $client->id, 'supplier_id' => null, 'category_id' => null,
        'amount_cents' => 750_000, 'cycle' => 'yearly', 'starts_on' => '2026-12-10', 'ends_on' => null, 'auto_renew' => true,
    ])->assertSessionHasNoErrors();
    $contract = Contract::query()->sole();
    $due = $contract->dues()->sole();

    $this->patch("/dues/{$due->id}/postpone", ['new_due_on' => '2026-12-20', 'reason' => 'Asked for time'])->assertSessionHasNoErrors();
    $this->post("/dues/{$due->id}/payments", ['amount_cents' => 750_000, 'account_id' => $account->id, 'method' => 'ccp', 'paid_on' => '2026-12-02'])->assertSessionHasNoErrors();
    $payment = Payment::query()->sole();
    $this->post("/payments/{$payment->id}/reverse", ['reason' => 'Bounced'])->assertSessionHasNoErrors();
    $this->patch("/contracts/{$contract->id}/status", ['status' => 'canceled', 'reason' => 'Client left'])->assertSessionHasNoErrors();

    expect(eventTypes($client))->toBe([
        'client.added',
        'contract.created',
        'due.created',
        'client.lifecycle_changed',
        'due.postponed',
        'payment.recorded',
        'payment.reversed',
        'contract.status_changed',
        // Canceling cancels the open due (one event for the batch) and ends the relationship.
        'due.canceled',
        'client.lifecycle_changed',
    ])->and($client->fresh()->lifecycle)->toBe(ClientLifecycle::Former)
        ->and(ClientEvent::query()->where('type', 'payment.recorded')->value('summary'))->toBe('Payment of 7,500.00 DA received (CCP)')
        ->and(ClientEvent::query()->whereNotNull('batch_uuid')->count())->toBe(ClientEvent::query()->count())
        ->and(ClientEvent::query()->where('actor_id', $owner->id)->count())->toBe(ClientEvent::query()->count());
});

test('money events stay out of the timeline of someone who sees no money, and no payload leaves the server', function () {
    $client = Client::factory()->create();
    $contract = Contract::factory()->create(['client_id' => $client->id, 'amount_cents' => 1_234_500]);

    DB::transaction(function () use ($client, $contract) {
        $writer = app(TimelineWriter::class);
        $writer->record(ClientEventType::ContractCreated, $client, $contract, ['type' => 'SaaS renewal', 'amount_cents' => 1_234_500, 'cycle' => 'yearly', 'starts_on' => '2026-01-01']);
        $writer->record(ClientEventType::InteractionLogged, $client, null, ['channel' => 'call', 'direction' => 'outbound', 'summary' => 'Agreed to renew']);
    });

    $this->actingAsRole(Role::Technical);
    $technical = $this->getJson("/clients/{$client->id}/timeline")->assertOk();

    expect(collect($technical->json('events'))->pluck('type')->all())->toBe(['interaction.logged'])
        ->and($technical->getContent())->not->toContain('1234500')->not->toContain('12,345.00')->not->toContain('payload');

    $this->actingAsRole(Role::AccountManager);
    $manager = $this->getJson("/clients/{$client->id}/timeline")->assertOk();

    expect(collect($manager->json('events'))->pluck('type')->sort()->values()->all())->toBe(['contract.created', 'interaction.logged'])
        ->and(collect($manager->json('events'))->firstWhere('type', 'contract.created')['link'])->toBe('/contracts/'.$contract->id);
});

test('the timeline filters by category, key moments and text, and pages with a cursor', function () {
    $client = Client::factory()->create();

    DB::transaction(function () use ($client) {
        $writer = app(TimelineWriter::class);

        foreach (range(1, 55) as $i) {
            $writer->record(ClientEventType::NoteAdded, $client, null, ['excerpt' => "note {$i}"], occurredAt: CarbonImmutable::parse('2026-01-01')->addDays($i));
        }

        $writer->record(ClientEventType::DecisionRecorded, $client, null, ['excerpt' => 'Move to yearly billing']);
        $writer->record(ClientEventType::InteractionLogged, $client, null, ['channel' => 'whatsapp', 'direction' => 'inbound', 'summary' => 'Asked for the invoice']);
    });

    $this->actingAsRole(Role::Owner);

    $first = $this->getJson("/clients/{$client->id}/timeline")->assertOk();
    expect($first->json('events'))->toHaveCount(50)->and($first->json('nextCursor'))->not->toBeNull();

    $second = $this->getJson("/clients/{$client->id}/timeline?cursor=".urlencode((string) $first->json('nextCursor')))->assertOk();
    expect($second->json('events'))->toHaveCount(7)->and($second->json('nextCursor'))->toBeNull();

    expect($this->getJson("/clients/{$client->id}/timeline?key=1")->json('events.*.type'))->toBe(['decision.recorded'])
        ->and($this->getJson("/clients/{$client->id}/timeline?categories[]=communication")->json('events.*.type'))->toBe(['interaction.logged'])
        ->and($this->getJson("/clients/{$client->id}/timeline?q=invoice")->json('events.*.type'))->toBe(['interaction.logged']);
});

test('only the owner pins and redacts; a redaction keeps the event, erases its text and records why', function () {
    $client = Client::factory()->create();
    $event = DB::transaction(fn () => app(TimelineWriter::class)->record(ClientEventType::NoteAdded, $client, null, ['excerpt' => 'Personal phone 0550 00 00 00']));

    $this->actingAsRole(Role::Finance);
    $this->post("/timeline/{$event->id}/pin", ['pinned' => true])->assertForbidden();
    $this->post("/timeline/{$event->id}/redact", ['reason' => 'x'])->assertForbidden();

    $owner = $this->actingAsRole(Role::Owner);
    $this->post("/timeline/{$event->id}/pin", ['pinned' => true])->assertRedirect();
    $this->post("/timeline/{$event->id}/redact", ['reason' => 'Private number'])->assertRedirect();

    $event->refresh();
    expect($event->pinned)->toBeTrue()
        ->and($event->summary)->toBe('Note (removed)')
        ->and($event->payload)->toBe([])
        ->and($event->redacted_by)->toBe($owner->id)
        ->and(Activity::query()->where('event', 'redacted')->sole()->properties->get('reason'))->toBe('Private number');
});

test('the backfill rebuilds history from earlier records once, as it was at the time', function () {
    $owner = User::factory()->owner()->create();
    $this->actingAs($owner);
    $client = Client::factory()->create();
    $contract = Contract::factory()->create(['client_id' => $client->id, 'cycle' => Cycle::Monthly, 'starts_on' => '2026-12-02', 'amount_cents' => 100_000]);
    $contract->update(['cycle' => Cycle::Yearly]);
    $due = Due::factory()->forClient($client)->create(['contract_id' => $contract->id, 'status' => DueStatus::Canceled, 'canceled_reason' => 'is already']);
    ClientEvent::query()->toBase()->delete();
    auth()->logout();

    Artisan::call('timeline:backfill');
    $count = ClientEvent::query()->count();
    Artisan::call('timeline:backfill');

    expect(Artisan::output())->toContain('written: 0');

    expect(ClientEvent::query()->count())->toBe($count)
        ->and(eventTypes($client))->toContain('client.added', 'contract.created', 'contract.amended', 'due.created', 'due.canceled')
        ->and(ClientEvent::query()->where('type', 'contract.created')->value('summary'))->toContain('monthly')
        ->and(ClientEvent::query()->where('type', 'contract.amended')->value('summary'))->toBe('Contract changed: cycle monthly → yearly')
        ->and(ClientEvent::query()->pluck('actor_type')->unique()->values()->all())->toBe([ActorType::Import])
        ->and(ClientEvent::query()->where('type', 'client.added')->value('summary'))->toBe('Added to Khazna');
});

test('a due that passes its date unpaid gets one overdue event, dated the next day', function () {
    $client = Client::factory()->create();
    Due::factory()->forClient($client)->create(['due_on' => '2026-11-20', 'period' => '2026-11-20', 'amount_due_cents' => 300_000]);
    Due::factory()->forClient($client)->create(['due_on' => '2026-12-20', 'period' => '2026-12-20']);
    Due::factory()->forClient($client)->create(['due_on' => '2026-11-01', 'period' => '2026-11-01', 'status' => DueStatus::Paid]);

    $this->artisan('timeline:overdue')->assertSuccessful();
    $this->artisan('timeline:overdue')->assertSuccessful();

    $event = ClientEvent::query()->sole();
    expect($event->type)->toBe(ClientEventType::DueOverdue)
        ->and($event->audience)->toBe(EventAudience::Billing)
        ->and($event->occurred_at->setTimezone('Africa/Algiers')->toDateString())->toBe('2026-11-21')
        ->and($event->summary)->toBe('Due of 20 Nov 2026 is overdue: 3,000.00 DA unpaid');
});

test('every general event type reads without an amount', function () {
    $sample = ['amount_cents' => 1_234_500, 'remaining_cents' => 1_234_500, 'total_cents' => 1_234_500, 'name' => 'X', 'label' => 'Y', 'excerpt' => 'Z', 'summary' => 'S', 'title' => 'T', 'channel' => 'call', 'direction' => 'outbound', 'from' => 'prospect', 'to' => 'active', 'fields' => ['name']];

    foreach (ClientEventType::cases() as $type) {
        if ($type->audience() === EventAudience::General) {
            expect($type->summary($sample))->not->toContain('12,345');
        }
    }
});

test('every action that changes a client relationship writes to the timeline, or says why not', function () {
    // Reads, helpers, and actions on records that are not a client's.
    $allowed = [
        'Clients/ClientAttributes.php' => 'normalizes input, writes nothing',
        'Clients/SyncClientTags.php' => 'called inside CreateClient and UpdateClient, which write the event',
        'Clients/ParseClientCsv.php' => 'reads a file',
        'Clients/DeleteClient.php' => 'a deleted client has no visible timeline; the audit log keeps it',
        'Contracts/ResolveContractAttributes.php' => 'validation only',
        'Contracts/StoreContractAttachment.php' => 'stores a file for CreateContract or UpdateContract',
        'Contracts/RecordCurrentPeriod.php' => 'through GenerateDues and RecordPayment, which write the events',
        'Payments/RecalculateDue.php' => 'recomputes a total after a payment, which has its event',
        'Notes/DeleteNote.php' => 'redacts the note\'s event through RedactEvent',
        'Payments/StorePaymentReceipt.php' => 'stores a file',
        'Payments/SaveAccount.php' => 'money accounts are not a client\'s',
        'Payments/ResolveHistoryAccount.php' => 'finds an account',
        'Payments/SettleDueBeforeKhazna.php' => 'through RecordPayment',
        'Milestones/CreateMilestones.php' => 'part of CreateContract',
        'Milestones/RebalanceMilestones.php' => 'reshapes a project\'s plan; the amounts are on its dues',
        'Milestones/ReviveMilestoneDues.php' => 'part of ChangeContractStatus',
        'Notes/UpdateNote.php' => 'the timeline keeps what was first written; edits are audited',
        'Timeline/TimelineWriter.php' => 'is the writer',
        'Timeline/PinEvent.php' => 'changes an event',
        'Timeline/RedactEvent.php' => 'changes an event',
        'History/RecordHistoryMilestone.php' => null,
        'Contracts/SyncContractAmount.php' => 'derives the amount from the lines; ContractAmended is written by the caller',
        'Contracts/SaveContractLines.php' => 'returns the line changes for the caller\'s ContractAmended; the mailbox count goes through SetMailboxCount',
        'Services/ServiceAttributes.php' => 'normalizes input, writes nothing',
        'Services/ServiceBilling.php' => 'a value object: what pays for a new service',
        'Services/RecordStatusChange.php' => 'writes the status history row; its caller writes the event',
        'Services/EndContractServices.php' => 'ends each service through ChangeServiceStatus, which writes the events',
        'Services/ApplyScheduledEnds.php' => 'ends each service through ChangeServiceStatus, which writes the events',
        'Services/ProvisionService.php' => 'sets up the deadlines and monitors of a service going live; nothing has happened yet',
        'Renewals/LocateRenewal.php' => 'finds or opens the renewal\'s due',
        'Renewals/SendRenewalReminder.php' => 'through BuildDueReminder, which writes the reminder event',
        'Deadlines/EnsureDefaultDeadlines.php' => 'proposes the dates to watch; nothing has happened yet',
        'Deadlines/SaveDeadline.php' => 'a date to watch is not an event; changes are audited',
        'Deadlines/DismissDeadline.php' => 'nothing happened with the client; audited with its reason',
        'Deadlines/MoveTargetApiDeadlines.php' => 'follows a settings change; audited',
        'Deadlines/TeamMembership.php' => 'finds the deadlines of an Apple team',
        'Monitors/EnsureDefaultMonitors.php' => 'sets up checks; only a change of status is an event (MON-03)',
        'Monitors/RunDueMonitors.php' => 'through RunMonitor, which writes the status changes',
        'Credentials/UpdateCredential.php' => 'a credential\'s details are audited; only its secret changing is an event (VLT-06)',
        'Credentials/RevealCredential.php' => 'reveals go to the vault access log, never the timeline (VLT-10)',
        'Credentials/RevealRefused.php' => 'the answer to a refused reveal',
        'Credentials/CredentialInput.php' => 'reads the form',
        'Credentials/CredentialEvent.php' => 'the payload the writers use',
        'Credentials/NotifyRotationsDue.php' => 'a notification; nothing happened with the client',
        'Credentials/ReportVaultOffboarding.php' => 'about a person of ours, not a client',
    ];

    $base = app_path('Actions');
    $missing = [];

    foreach (['Clients', 'Contacts', 'Contracts', 'Dues', 'Payments', 'Milestones', 'Notes', 'Interactions', 'History', 'Attachments', 'Timeline', 'Services', 'Renewals', 'Deadlines', 'Monitors', 'Credentials'] as $folder) {
        foreach (glob("{$base}/{$folder}/*.php") ?: [] as $file) {
            $relative = $folder.'/'.basename($file);

            if (isset($allowed[$relative]) && $allowed[$relative] !== null) {
                continue;
            }

            if (! str_contains((string) file_get_contents($file), 'TimelineWriter')) {
                $missing[] = $relative;
            }
        }
    }

    expect($missing)->toBe([]);
});
