<?php

namespace App\Data;

use App\Enums\InteractionChannel;
use App\Enums\InteractionDirection;
use App\Models\Interaction;
use App\Support\AlgerianDate;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An interaction, as listed among follow-ups. Needs client, contact and followUpUser loaded. */
#[TypeScript]
class InteractionData extends Data
{
    public function __construct(
        public int $id,
        public int $clientId,
        public string $clientName,
        public ?string $contactName,
        public InteractionChannel $channel,
        public string $channelLabel,
        public InteractionDirection $direction,
        public string $occurredAt,
        public string $summary,
        public ?string $details,
        public ?string $followUpOn,
        public ?string $followUpUserName,
        public bool $followUpOverdue,
        public bool $followUpDone,
    ) {}

    public static function fromInteraction(Interaction $interaction): self
    {
        $followUp = $interaction->follow_up_on?->toDateString();

        return new self(
            id: $interaction->id,
            clientId: $interaction->client_id,
            clientName: $interaction->client->name ?? '',
            contactName: $interaction->contact?->name,
            channel: $interaction->channel,
            channelLabel: $interaction->channel->label(),
            direction: $interaction->direction,
            occurredAt: $interaction->occurred_at->toIso8601String(),
            summary: $interaction->summary,
            details: $interaction->details,
            followUpOn: $followUp,
            followUpUserName: $interaction->followUpUser?->name,
            followUpOverdue: $followUp !== null && $interaction->follow_up_done_at === null && $followUp < AlgerianDate::todayString(),
            followUpDone: $interaction->follow_up_done_at !== null,
        );
    }
}
