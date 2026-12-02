<?php

use App\Documents\ClientStatement;
use App\Enums\AccountType;
use App\Enums\Cycle;
use App\Enums\DatePrecision;
use App\Enums\DueStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\Due;
use App\Models\Interaction;
use App\Models\Note;
use App\Models\Office;
use App\Models\Payment;
use App\Models\User;
use App\Support\Metrics\DashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(fn () => CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-02 10:00:00', 'Africa/Algiers')));
afterEach(fn () => CarbonImmutable::setTestNow());

test('notes: a warning is always on show, a decision is a key moment, and text stays text', function () {
    $this->actingAsRole(Role::Technical);
    $client = Client::factory()->create();

    $this->post("/clients/{$client->id}/notes", ['kind' => 'warning', 'body' => 'Call the manager, not the accountant'])->assertSessionHasNoErrors();
    $this->post("/clients/{$client->id}/notes", ['kind' => 'decision', 'body' => 'Move to yearly billing <script>alert(1)</script>'])->assertSessionHasNoErrors();
    $this->post("/clients/{$client->id}/notes", ['kind' => 'runbook', 'body' => 'x'])->assertSessionHasErrors('kind');

    expect(Note::query()->where('kind', 'warning')->value('pinned'))->toBeTrue()
        ->and(ClientEvent::query()->where('type', 'decision.recorded')->value('importance'))->toBe(3)
        ->and(ClientEvent::query()->where('type', 'decision.recorded')->value('summary'))->toBe('Decision: Move to yearly billing alert(1)');

    $this->get("/clients/{$client->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('notes.0.kind', fn ($kind) => in_array($kind, ['warning', 'decision'], true))
        ->has('keyMoments', 1));
});

test('a note is edited by its author for a day or by the owner; removing it redacts its timeline entry', function () {
    $author = User::factory()->accountManager()->create();
    $client = Client::factory()->create();
    $this->actingAs($author)->post("/clients/{$client->id}/notes", ['kind' => 'note', 'body' => 'First']);
    $note = Note::query()->sole();

    $this->actingAs($author)->patch("/notes/{$note->id}", ['body' => 'Fixed typo'])->assertSessionHasNoErrors();
    expect($note->fresh()->body)->toBe('Fixed typo')->and($note->fresh()->edited_at)->not->toBeNull();

    CarbonImmutable::setTestNow(now()->addDays(2));
    $this->actingAs($author)->patch("/notes/{$note->id}", ['body' => 'Too late'])->assertForbidden();
    $this->actingAs($author)->delete("/notes/{$note->id}")->assertForbidden();

    $this->actingAsRole(Role::Owner);
    $this->delete("/notes/{$note->id}")->assertRedirect();

    expect(Note::query()->count())->toBe(0)
        ->and(ClientEvent::query()->sole()->summary)->toBe('Note (removed)');
});

test('an interaction with a follow-up lands on the right person\'s list until it is done', function () {
    $owner = User::factory()->owner()->create();
    $tech = User::factory()->create(['role' => Role::Technical]);
    $client = Client::factory()->create(['name' => 'Atlas']);

    $this->actingAs($owner)->post("/clients/{$client->id}/interactions", [
        'channel' => 'call',
        'direction' => 'outbound',
        'occurred_at' => '2026-12-02T09:15',
        'summary' => 'Agreed to renew in January',
        'follow_up_on' => '2026-12-05',
        'follow_up_user_id' => $tech->id,
    ])->assertSessionHasNoErrors();

    $this->actingAs($owner)->post("/clients/{$client->id}/interactions", [
        'channel' => 'call', 'direction' => 'outbound', 'occurred_at' => '2026-12-09T09:00', 'summary' => 'Future',
    ])->assertSessionHasErrors('occurred_at');

    $interaction = Interaction::query()->sole();
    expect(ClientEvent::query()->where('type', 'interaction.logged')->value('summary'))->toBe('Call: Agreed to renew in January');

    $this->actingAs($tech)->get('/follow-ups')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('upcoming', 1)->where('upcoming.0.clientName', 'Atlas'));
    $this->actingAs($owner)->get('/follow-ups')->assertInertia(fn (AssertableInertia $page) => $page->has('upcoming', 0));
    $this->actingAs($owner)->get('/follow-ups?user=all')->assertInertia(fn (AssertableInertia $page) => $page->has('upcoming', 1));

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 09:00', 'Africa/Algiers'));
    $this->actingAs($tech)->get('/follow-ups')->assertInertia(fn (AssertableInertia $page) => $page->has('overdue', 1));

    $this->actingAs($tech)->post("/interactions/{$interaction->id}/complete")->assertRedirect();
    $this->actingAs($tech)->post("/interactions/{$interaction->id}/complete")->assertSessionHasErrors('follow_up');

    expect($interaction->fresh()->follow_up_done_at)->not->toBeNull()
        ->and(ClientEvent::query()->where('type', 'follow_up.completed')->count())->toBe(1);
});

test('a past event is dated as precisely as it is known', function () {
    $this->actingAsRole(Role::AccountManager);
    $client = Client::factory()->create();

    $this->post("/clients/{$client->id}/history", [
        'title' => 'First website delivered', 'description' => 'WordPress, 5 pages', 'date' => '2020-07-14', 'precision' => 'year',
    ])->assertSessionHasNoErrors();
    $this->post("/clients/{$client->id}/history", ['title' => 'x', 'date' => '2027-01-01', 'precision' => 'day'])->assertSessionHasErrors('date');

    $event = ClientEvent::query()->sole();
    expect($event->occurred_at->setTimezone('Africa/Algiers')->toDateString())->toBe('2020-01-01')
        ->and($event->occurred_precision)->toBe(DatePrecision::Year)
        ->and($event->importance)->toBe(3);

    $this->getJson("/clients/{$client->id}/timeline")
        ->assertJsonPath('events.0.dateLabel', '2020')
        ->assertJsonPath('events.0.body', 'WordPress, 5 pages')
        ->assertJsonPath('events.0.recordedLater', '02 Dec 2026');
});

test('past payments are imported per period at their own price, skip what is known, and move no cash', function () {
    $owner = $this->actingAsRole(Role::Owner);
    $office = Office::factory()->create();
    $cash = Account::factory()->forOffice($office)->create(['type' => AccountType::Cash, 'opening_balance_cents' => 0]);
    $client = Client::factory()->create();
    // Entered with its last renewal as start date, as on 2 Dec.
    $contract = Contract::factory()->create(['client_id' => $client->id, 'cycle' => Cycle::Yearly, 'starts_on' => '2026-01-02', 'amount_cents' => 750_000]);
    Due::factory()->forClient($client)->create(['contract_id' => $contract->id, 'period' => '2025-01-02', 'due_on' => '2025-01-02', 'amount_due_cents' => 700_000]);

    $periods = $this->getJson("/contracts/{$contract->id}/past-periods?years=3")->assertOk()->json('periods');
    expect(collect($periods)->pluck('period')->all())->toBe(['2023-01-02', '2024-01-02', '2025-01-02', '2026-01-02'])
        ->and(collect($periods)->firstWhere('period', '2025-01-02')['recorded'])->toBeTrue();

    $this->post("/contracts/{$contract->id}/past-payments", ['rows' => [
        ['period' => '2023-01-02', 'amount_cents' => 500_000, 'paid_on' => '2023-01-10'],
        ['period' => '2024-01-02', 'amount_cents' => 600_000],
        ['period' => '2025-01-02', 'amount_cents' => 700_000],
    ]])->assertSessionHasNoErrors();

    $dues = Due::query()->where('contract_id', $contract->id)->orderBy('period')->get();
    expect($dues->map(fn (Due $due) => [$due->period->toDateString(), $due->amount_due_cents, $due->status])->all())->toBe([
        ['2023-01-02', 500_000, DueStatus::Paid],
        ['2024-01-02', 600_000, DueStatus::Paid],
        ['2025-01-02', 700_000, DueStatus::Pending],
    ])
        ->and(Payment::query()->pluck('method')->unique()->values()->all())->toBe([PaymentMethod::Historical])
        ->and($cash->balanceCents())->toBe(0)
        ->and((new DashboardMetrics($owner, null))->collectedThisMonth())->toBe(0);

    // Each payment sits at its own date, imported; one more line says who imported them.
    $payments = ClientEvent::query()->where('type', 'payment.recorded')->orderBy('occurred_at')->get();
    expect($payments->map(fn (ClientEvent $event) => $event->occurred_at->setTimezone('Africa/Algiers')->toDateString())->all())->toBe(['2023-01-10', '2024-01-02'])
        ->and($payments->pluck('actor_type')->map->value->unique()->all())->toBe(['import'])
        ->and(ClientEvent::query()->where('type', 'history.payments_imported')->value('summary'))->toBe('2 past payments recorded, 02 Jan 2023 to 02 Jan 2024: 11,000.00 DA')
        ->and(ClientEvent::query()->where('type', 'due.created')->count())->toBe(0);

    $this->post("/contracts/{$contract->id}/past-payments", ['rows' => [['period' => '2023-03-02', 'amount_cents' => 1]]])
        ->assertSessionHasErrors('rows.0.period');
    $this->post("/contracts/{$contract->id}/past-payments", ['rows' => [['period' => '2027-01-02', 'amount_cents' => 1]]])
        ->assertSessionHasErrors('rows.0.period');

    $this->actingAsRole(Role::AccountManager);
    $this->post("/contracts/{$contract->id}/past-payments", ['rows' => [['period' => '2022-01-02', 'amount_cents' => 1]]])->assertForbidden();
});

test('the client statement lists payments from before Khazna apart from money received', function () {
    $owner = $this->actingAsRole(Role::Owner);
    Office::factory()->create();
    $client = Client::factory()->create();
    $contract = Contract::factory()->create(['client_id' => $client->id, 'cycle' => Cycle::Yearly, 'starts_on' => '2026-01-02', 'amount_cents' => 750_000]);
    $this->post("/contracts/{$contract->id}/past-payments", ['rows' => [['period' => '2026-01-02', 'amount_cents' => 750_000]]])->assertSessionHasNoErrors();

    $data = app(ClientStatement::class)->build($client, $owner, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));

    expect($data['payments'])->toHaveCount(0)
        ->and($data['receivedCents'])->toBe(0)
        ->and($data['earlierPayments'])->toHaveCount(1)
        ->and($data['earlierCents'])->toBe(750_000);
});

test('files are stored privately under a random name and served with a fixed type', function () {
    Storage::fake(Attachment::DISK);
    $this->actingAsRole(Role::AccountManager);
    $client = Client::factory()->create();

    $this->post("/clients/{$client->id}/attachments", [
        'file' => UploadedFile::fake()->create('Contrat signé.pdf', 120, 'application/pdf'),
        'kind' => 'contract_scan',
    ])->assertSessionHasNoErrors();
    $this->post("/clients/{$client->id}/attachments", [
        'file' => UploadedFile::fake()->create('evil.html', 1, 'text/html'),
        'kind' => 'document',
    ])->assertSessionHasErrors('file');

    $file = Attachment::query()->sole();
    expect($file->original_name)->toBe('Contrat signé.pdf')
        ->and($file->path)->not->toContain('Contrat')
        ->and(ClientEvent::query()->where('type', 'file.attached')->value('summary'))->toBe('File added: Contrat signé.pdf');
    Storage::disk(Attachment::DISK)->assertExists($file->path);

    $this->actingAsRole(Role::Technical);
    $this->get("/attachments/{$file->id}")->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Type', 'application/pdf');
    $this->delete("/attachments/{$file->id}")->assertForbidden();
    $this->post("/clients/{$client->id}/attachments", ['file' => UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'), 'kind' => 'document'])->assertForbidden();

    $this->actingAsRole(Role::Owner);
    $this->delete("/attachments/{$file->id}")->assertRedirect();
    expect(Attachment::query()->count())->toBe(0);
    $this->get("/attachments/{$file->id}")->assertNotFound();
});
