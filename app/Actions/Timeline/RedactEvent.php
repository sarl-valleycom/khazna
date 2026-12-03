<?php

namespace App\Actions\Timeline;

use App\Models\ClientEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Blanks an event's text and facts (personal data entered by mistake). The type, date and
 * author stay, so the history still shows that something happened and who removed it.
 */
class RedactEvent
{
    public function handle(User $actor, ClientEvent $event, ?string $reason = null): ClientEvent
    {
        return DB::transaction(function () use ($actor, $event, $reason): ClientEvent {
            $event = ClientEvent::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->isRedacted()) {
                return $event;
            }

            $event->update([
                'summary' => $event->type->label().' (removed)',
                'payload' => [],
                'redacted_at' => now(),
                'redacted_by' => $actor->id,
            ]);

            // The timeline keeps no trace of the text; the audit log keeps who removed it and why.
            activity('audit')
                ->performedOn($event)
                ->causedBy($actor)
                ->event('redacted')
                ->withProperties(['client_id' => $event->client_id, 'type' => $event->type->value, 'reason' => $reason])
                ->log('redacted');

            return $event;
        });
    }
}
