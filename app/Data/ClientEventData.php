<?php

namespace App\Data;

use App\Enums\ActorType;
use App\Enums\ClientEventType;
use App\Enums\DatePrecision;
use App\Enums\EventCategory;
use App\Models\ClientEvent;
use App\Support\Dates;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One line of a client's timeline. The payload itself never leaves the server: only the
 * summary written for it and, for past events, their description.
 */
#[TypeScript]
class ClientEventData extends Data
{
    /**
     * @param  array{pin: bool, redact: bool}  $abilities
     */
    public function __construct(
        public int $id,
        public ClientEventType $type,
        public string $typeLabel,
        public EventCategory $category,
        public int $importance,
        public string $occurredAt,
        public DatePrecision $precision,
        public string $dateLabel,
        public int $year,
        public string $month,
        public ?string $actorName,
        public ActorType $actorType,
        public string $summary,
        public ?string $body,
        public ?string $link,
        public bool $pinned,
        public ?string $recordedLater,
        public bool $redacted,
        public array $abilities,
    ) {}

    /** Needs the actor loaded. The link is computed in bulk by ClientTimelineQuery. */
    public static function fromEvent(ClientEvent $event, bool $canModerate, ?string $link = null): self
    {
        $local = $event->occurred_at->setTimezone('Africa/Algiers');
        $recorded = $event->created_at;
        // Entered well after it happened (history, a late note): say so, the date alone would mislead.
        $late = $recorded !== null && $recorded->diffInDays($event->occurred_at, true) > 7;

        return new self(
            id: $event->id,
            type: $event->type,
            typeLabel: $event->type->label(),
            category: $event->category,
            importance: $event->importance,
            occurredAt: $event->occurred_at->toIso8601String(),
            precision: $event->occurred_precision,
            dateLabel: Dates::withPrecision($event->occurred_at, $event->occurred_precision),
            year: $local->year,
            month: $local->format('Y-m'),
            actorName: $event->actor?->name,
            actorType: $event->actor_type,
            summary: $event->summary,
            body: is_string($event->payload['description'] ?? null) ? $event->payload['description'] : null,
            link: $link,
            pinned: $event->pinned,
            recordedLater: $late ? $recorded->setTimezone('Africa/Algiers')->format('d M Y') : null,
            redacted: $event->isRedacted(),
            abilities: ['pin' => $canModerate, 'redact' => $canModerate && ! $event->isRedacted()],
        );
    }
}
