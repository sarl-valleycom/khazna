<?php

namespace App\Actions\Interactions;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DatePrecision;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Interaction;
use App\Models\User;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A call, message, meeting or visit, and optionally who follows up and when. */
class LogInteraction
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    /**
     * @param  array<string, mixed>  $data  Validated InteractionRequest data.
     */
    public function handle(User $actor, Client $client, array $data): Interaction
    {
        $contactId = isset($data['contact_id']) ? (int) $data['contact_id'] : null;

        return DB::transaction(function () use ($actor, $client, $data, $contactId): Interaction {
            $contact = $contactId === null ? null : Contact::query()->where('client_id', $client->id)->find($contactId);

            if ($contactId !== null && $contact === null) {
                throw ValidationException::withMessages(['contact_id' => __('Choose one of this client\'s contacts.')]);
            }

            $occurredAt = isset($data['occurred_at'])
                ? CarbonImmutable::parse((string) $data['occurred_at'], 'Africa/Algiers')
                : AlgerianDate::now();

            if ($occurredAt->gt(AlgerianDate::now()->addMinutes(5))) {
                throw ValidationException::withMessages(['occurred_at' => __('An interaction cannot be in the future. Set a follow-up instead.')]);
            }

            $followUpOn = $data['follow_up_on'] ?? null;

            $interaction = Interaction::query()->create([
                'client_id' => $client->id,
                'contact_id' => $contact?->id,
                'user_id' => $actor->id,
                'channel' => $data['channel'],
                'direction' => $data['direction'],
                'occurred_at' => $occurredAt->utc(),
                'summary' => trim((string) $data['summary']),
                'details' => isset($data['details']) && trim((string) $data['details']) !== '' ? trim((string) $data['details']) : null,
                'outcome' => $data['outcome'] ?? null,
                'follow_up_on' => $followUpOn,
                'follow_up_user_id' => $followUpOn === null ? null : (int) ($data['follow_up_user_id'] ?? $actor->id),
            ]);

            $this->timeline->record(ClientEventType::InteractionLogged, $client, $interaction, [
                'channel' => $interaction->channel->value,
                'direction' => $interaction->direction->value,
                'summary' => $interaction->summary,
                'contact' => $contact?->name,
                'outcome' => $interaction->outcome?->value,
                'follow_up_on' => $interaction->follow_up_on?->toDateString(),
            ], occurredAt: $occurredAt, precision: DatePrecision::Exact, actor: $actor);

            return $interaction;
        });
    }
}
