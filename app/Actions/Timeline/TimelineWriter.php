<?php

namespace App\Actions\Timeline;

use App\Enums\ActorType;
use App\Enums\ClientEventType;
use App\Enums\DatePrecision;
use App\Models\ClientEvent;
use App\Models\User;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * The only code that writes client_events, the way LedgerWriter is the only code that
 * writes ledger entries. Callers run it inside their own transaction, so an event exists
 * exactly when the change it describes was committed.
 *
 * Scoped per request or job: every event written while handling one user action shares a
 * batch id, so "service ended, contract canceled, client became former" read as one step.
 */
class TimelineWriter
{
    /** Payload keys that could hold a secret. Nothing like this ever reaches the timeline. */
    private const FORBIDDEN_KEY = '/(password|secret|token|auth_?code|api_?key|private_?key|passphrase)/i';

    private ?string $batch = null;

    private int $quiet = 0;

    private ?ActorType $actorOverride = null;

    /**
     * @param  int|Model|null  $client  A client or its id. Events exist only for clients: a supplier
     *                                  or salary due passes null and nothing is written.
     * @param  array<string, mixed>  $payload
     */
    public function record(
        ClientEventType $type,
        int|Model|null $client,
        ?Model $subject = null,
        array $payload = [],
        ?CarbonInterface $occurredAt = null,
        DatePrecision $precision = DatePrecision::Exact,
        ?int $serviceId = null,
        ?string $dedupeKey = null,
        ?User $actor = null,
    ): ?ClientEvent {
        $clientId = $client instanceof Model ? (int) $client->getKey() : $client;

        if ($clientId === null || $this->quiet > 0) {
            return null;
        }

        if (DB::transactionLevel() === 0) {
            throw new LogicException('Write timeline events inside the transaction of the change they describe.');
        }

        $this->assertNoSecrets($payload);

        $actor ??= auth()->user() instanceof User ? auth()->user() : null;
        $actorType = $this->actorOverride ?? ($actor !== null ? ActorType::User : ActorType::System);

        $attributes = [
            'client_id' => $clientId,
            'service_id' => $serviceId,
            'type' => $type,
            'category' => $type->category(),
            'audience' => $type->audience(),
            'importance' => $type->importance(),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'occurred_at' => ($occurredAt === null ? AlgerianDate::now() : CarbonImmutable::instance($occurredAt))->utc(),
            'occurred_precision' => $precision,
            'actor_type' => $actorType,
            'actor_id' => $actorType === ActorType::User ? $actor?->id : null,
            'summary' => $type->summary($payload),
            'payload' => $payload,
            'batch_uuid' => $actorType === ActorType::User ? ($this->batch ??= (string) Str::uuid()) : null,
        ];

        if ($dedupeKey === null) {
            return ClientEvent::query()->create($attributes);
        }

        // A job or backfill that runs twice must not write twice.
        return ClientEvent::query()->createOrFirst(['dedupe_key' => $dedupeKey], $attributes);
    }

    /**
     * Run without writing events, when the caller writes one summary event instead
     * (for example ten past payments imported at once).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function quietly(callable $callback): mixed
    {
        $this->quiet++;

        try {
            return $callback();
        } finally {
            $this->quiet--;
        }
    }

    /**
     * Events written by $callback are marked as imported from older data.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function asImport(callable $callback): mixed
    {
        $previous = $this->actorOverride;
        $this->actorOverride = ActorType::Import;

        try {
            return $callback();
        } finally {
            $this->actorOverride = $previous;
        }
    }

    /**
     * A calendar date (an Algiers DATE column) as a business time: the moment it was
     * recorded when that is the same day, otherwise the start of that day, known to the day.
     *
     * @return array{0: CarbonImmutable, 1: DatePrecision}
     */
    public static function fromDate(CarbonInterface|string $date): array
    {
        $day = $date instanceof CarbonInterface ? $date->toDateString() : substr($date, 0, 10);

        if ($day === AlgerianDate::todayString()) {
            return [AlgerianDate::now(), DatePrecision::Exact];
        }

        return [CarbonImmutable::parse($day, 'Africa/Algiers')->startOfDay(), DatePrecision::Day];
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function assertNoSecrets(array $payload): void
    {
        foreach ($payload as $key => $value) {
            if (is_string($key) && preg_match(self::FORBIDDEN_KEY, $key) === 1) {
                throw new InvalidArgumentException("A timeline payload cannot carry \"{$key}\".");
            }

            if (is_array($value)) {
                $this->assertNoSecrets($value);
            }
        }
    }
}
