<?php

namespace App\Console\Commands;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\Cycle;
use App\Enums\DatePrecision;
use App\Enums\DueStatus;
use App\Enums\PaymentMethod;
use App\Models\Activity;
use App\Models\Client;
use App\Models\ClientEvent;
use App\Models\Contract;
use App\Models\Due;
use App\Models\DuePostponement;
use App\Models\DueReminder;
use App\Models\Milestone;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Builds the client timeline from what Khazna recorded before the timeline existed:
 * clients, contracts and their changes (from the audit log), dues, postponements,
 * payments, reminders and milestones. Every event is marked as imported and carries a
 * dedupe key, so a second run writes nothing.
 */
class TimelineBackfillCommand extends Command
{
    protected $signature = 'timeline:backfill';

    protected $description = 'Write timeline events for everything recorded before the timeline existed (safe to run again)';

    private int $written = 0;

    /** When the timeline started writing events itself: anything recorded since already has its event. */
    private ?CarbonImmutable $liveSince = null;

    public function handle(TimelineWriter $timeline): int
    {
        // The console may run this command twice in one process: count each run on its own.
        $this->written = 0;

        $liveSince = ClientEvent::query()->whereNull('dedupe_key')->min('created_at');
        $this->liveSince = $liveSince === null ? null : $this->utc($liveSince);

        $timeline->asImport(function () use ($timeline): void {
            $this->clients($timeline);
            $this->contracts($timeline);
            $this->contractChanges($timeline);
            $this->dues($timeline);
            $this->postponements($timeline);
            $this->payments($timeline);
            $this->reminders($timeline);
            $this->milestones($timeline);
        });

        $this->info("Timeline events written: {$this->written}.");

        return self::SUCCESS;
    }

    private function clients(TimelineWriter $timeline): void
    {
        Client::withTrashed()->lazyById(200)->each(fn (Client $client) => $this->write(
            $timeline, ClientEventType::ClientAdded, $client->id, $client,
            ['name' => $client->name, 'imported' => false],
            $this->utc($client->created_at), DatePrecision::Exact,
            'backfill:client.added:'.$client->id,
        ));
    }

    /** As the contract was when created (from the audit log), not as it is now: later changes have their own events. */
    private function contracts(TimelineWriter $timeline): void
    {
        Contract::withTrashed()->whereNotNull('client_id')->lazyById(200)->each(function (Contract $contract) use ($timeline): void {
            $created = Activity::query()
                ->where('subject_type', $contract->getMorphClass())
                ->where('subject_id', $contract->id)
                ->where('event', 'created')
                ->orderBy('id')
                ->first();
            $original = $created?->properties?->get('attributes');
            $original = is_array($original) ? $original : [];
            $cycle = Cycle::tryFrom((string) ($original['cycle'] ?? '')) ?? $contract->cycle;

            $this->write($timeline, ClientEventType::ContractCreated, (int) $contract->client_id, $contract, [
                'type' => $contract->type->label(),
                'amount_cents' => (int) ($original['amount_cents'] ?? $contract->amount_cents),
                'cycle' => strtolower($cycle->label()),
                'starts_on' => $this->plain($original['starts_on'] ?? null) ?? $contract->starts_on->toDateString(),
            ], $this->utc($contract->created_at), DatePrecision::Exact, 'backfill:contract.created:'.$contract->id);
        });
    }

    /** Status changes and schedule or amount changes, as the audit log recorded them. */
    private function contractChanges(TimelineWriter $timeline): void
    {
        $contracts = Contract::withTrashed()->whereNotNull('client_id')->pluck('client_id', 'id');

        Activity::query()
            ->where('subject_type', (new Contract)->getMorphClass())
            ->where('event', 'updated')
            ->orderBy('id')
            ->lazyById(200)
            ->each(function (Activity $activity) use ($timeline, $contracts): void {
                $clientId = $contracts[$activity->subject_id] ?? null;
                $properties = $activity->properties?->toArray() ?? [];
                $new = $properties['attributes'] ?? [];
                $old = $properties['old'] ?? [];

                if ($clientId === null || ! is_array($new)) {
                    return;
                }

                $contract = Contract::withTrashed()->find($activity->subject_id);

                if (isset($new['status'])) {
                    $this->write($timeline, ClientEventType::ContractStatusChanged, $clientId, $contract, [
                        'from' => $old['status'] ?? null,
                        'to' => match ($new['status']) {
                            'active' => 'resumed',
                            default => $new['status'],
                        },
                        'reason' => $properties['reason'] ?? null,
                    ], $this->utc($activity->created_at), DatePrecision::Exact, 'backfill:contract.status:'.$activity->id);
                }

                $changes = [];

                foreach (['amount_cents', 'cycle', 'starts_on', 'ends_on', 'auto_renew'] as $field) {
                    if (array_key_exists($field, $new)) {
                        $changes[$field] = [$this->plain($old[$field] ?? null), $this->plain($new[$field])];
                    }
                }

                if ($changes !== []) {
                    $this->write($timeline, ClientEventType::ContractAmended, $clientId, $contract, ['changes' => $changes],
                        $this->utc($activity->created_at), DatePrecision::Exact, 'backfill:contract.amended:'.$activity->id);
                }
            });
    }

    private function dues(TimelineWriter $timeline): void
    {
        Due::withTrashed()->whereNotNull('client_id')->lazyById(200)->each(function (Due $due) use ($timeline): void {
            $clientId = (int) $due->client_id;

            $this->write($timeline, ClientEventType::DueCreated, $clientId, $due, [
                'kind' => $due->kind->value,
                'due_on' => $due->due_on?->toDateString(),
                'amount_cents' => $due->amount_due_cents,
            ], $this->utc($due->created_at), DatePrecision::Exact, 'backfill:due.created:'.$due->id);

            if ($due->status === DueStatus::Canceled) {
                // When it was canceled: the audit log knows; the row's last update is the fallback.
                $canceledAt = Activity::query()
                    ->where('subject_type', $due->getMorphClass())
                    ->where('subject_id', $due->id)
                    ->where('event', 'updated')
                    ->where('properties', 'like', '%"canceled"%')
                    ->orderBy('id')
                    ->value('created_at');

                $this->write($timeline, ClientEventType::DueCanceled, $clientId, $due, [
                    'due_on' => $due->due_on?->toDateString(),
                    'amount_cents' => $due->amount_due_cents,
                    'reason' => $due->canceled_reason,
                ], $this->utc($canceledAt ?? $due->updated_at), DatePrecision::Exact, 'backfill:due.canceled:'.$due->id);
            }
        });
    }

    private function postponements(TimelineWriter $timeline): void
    {
        DuePostponement::query()->with('due')->lazyById(200)->each(function (DuePostponement $postponement) use ($timeline): void {
            $due = $postponement->due;

            if ($due === null || $due->client_id === null) {
                return;
            }

            $this->write($timeline, ClientEventType::DuePostponed, $due->client_id, $due, [
                'from' => $postponement->old_due_on->toDateString(),
                'to' => $postponement->new_due_on->toDateString(),
                'reason' => $postponement->reason,
                'amount_cents' => $due->amount_due_cents,
            ], $this->utc($postponement->created_at), DatePrecision::Exact, 'backfill:due.postponed:'.$postponement->id);
        });
    }

    private function payments(TimelineWriter $timeline): void
    {
        Payment::withTrashed()->with('due')->lazyById(200)->each(function (Payment $payment) use ($timeline): void {
            $due = $payment->due;
            $clientId = $due?->client_id;

            if ($due === null || $clientId === null) {
                return;
            }

            // Recorded the day it was paid: the moment it was recorded. Otherwise: that day.
            $created = $this->utc($payment->created_at);
            $sameDay = $created->setTimezone('Africa/Algiers')->toDateString() === $payment->paid_on->toDateString();

            $this->write($timeline, ClientEventType::PaymentRecorded, $clientId, $payment, [
                'amount_cents' => $payment->amount_cents,
                'method' => $payment->method->label(),
                'paid_on' => $payment->paid_on->toDateString(),
                'due_on' => $due->due_on?->toDateString(),
                'historical' => $payment->method === PaymentMethod::Historical,
            ], $sameDay ? $created : CarbonImmutable::parse($payment->paid_on->toDateString(), 'Africa/Algiers'),
                $sameDay ? DatePrecision::Exact : DatePrecision::Day, 'backfill:payment.recorded:'.$payment->id, recordedAt: $created);

            if ($payment->reversed_at !== null) {
                $this->write($timeline, ClientEventType::PaymentReversed, $clientId, $payment, [
                    'amount_cents' => $payment->amount_cents,
                    'paid_on' => $payment->paid_on->toDateString(),
                    'reason' => $payment->reversal_reason,
                ], $this->utc($payment->reversed_at), DatePrecision::Exact, 'backfill:payment.reversed:'.$payment->id);
            }
        });
    }

    private function reminders(TimelineWriter $timeline): void
    {
        DueReminder::query()->with('due')->lazyById(200)->each(function (DueReminder $reminder) use ($timeline): void {
            $due = $reminder->due;

            if ($due === null || $due->client_id === null) {
                return;
            }

            $this->write($timeline, ClientEventType::ReminderSent, $due->client_id, $reminder, [
                'channel' => 'WhatsApp',
                'due_on' => $due->due_on?->toDateString(),
                'amount_cents' => $due->amount_due_cents,
            ], $this->utc($reminder->created_at), DatePrecision::Exact, 'backfill:reminder.sent:'.$reminder->id);
        });
    }

    private function milestones(TimelineWriter $timeline): void
    {
        $clients = Contract::withTrashed()->whereNotNull('client_id')->pluck('client_id', 'id');

        Milestone::query()->lazyById(200)->each(function (Milestone $milestone) use ($timeline, $clients): void {
            $clientId = $clients[$milestone->contract_id] ?? null;

            if ($clientId === null) {
                return;
            }

            if ($milestone->delivered_at !== null) {
                $this->write($timeline, ClientEventType::MilestoneDelivered, $clientId, $milestone, ['label' => $milestone->label],
                    CarbonImmutable::parse($milestone->delivered_at->toDateString(), 'Africa/Algiers'), DatePrecision::Day,
                    'backfill:milestone.delivered:'.$milestone->id);
            }

            if ($milestone->requested_at !== null) {
                $this->write($timeline, ClientEventType::MilestoneRequested, $clientId, $milestone, [
                    'label' => $milestone->label,
                    'amount_cents' => $milestone->amount_cents,
                ], $this->utc($milestone->requested_at), DatePrecision::Exact, 'backfill:milestone.requested:'.$milestone->id);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function write(TimelineWriter $timeline, ClientEventType $type, int $clientId, ?Model $subject, array $payload, CarbonImmutable $occurredAt, DatePrecision $precision, string $key, ?CarbonImmutable $recordedAt = null): void
    {
        // Recorded once the timeline was live: the action that did it already wrote its event
        // (without a dedupe key), so writing it here would show it twice.
        if ($this->liveSince !== null && ($recordedAt ?? $occurredAt)->gte($this->liveSince)) {
            return;
        }

        // Things that happen once per record: an event already written live for it is the same one.
        $oncePerSubject = ! in_array($type, [ClientEventType::ContractStatusChanged, ClientEventType::ContractAmended, ClientEventType::DuePostponed], true);

        if ($oncePerSubject && $subject !== null && ClientEvent::query()
            ->whereNull('dedupe_key')
            ->where('type', $type->value)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->exists()) {
            return;
        }

        DB::transaction(function () use ($timeline, $type, $clientId, $subject, $payload, $occurredAt, $precision, $key): void {
            $event = $timeline->record($type, $clientId, $subject, $payload, $occurredAt, $precision, dedupeKey: $key);

            if ($event?->wasRecentlyCreated === true) {
                $this->written++;
            }
        });
    }

    private function utc(mixed $value): CarbonImmutable
    {
        return $value === null ? CarbonImmutable::now('UTC') : CarbonImmutable::parse((string) $value, 'UTC');
    }

    private function plain(mixed $value): string|int|bool|null
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) === 1) {
            return substr($value, 0, 10);
        }

        return match (true) {
            is_string($value), is_int($value), is_bool($value), $value === null => $value,
            default => (string) json_encode($value),
        };
    }
}
