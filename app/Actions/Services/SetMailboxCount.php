<?php

namespace App\Actions\Services;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ServiceKind;
use App\Models\Service;
use App\Models\User;

/**
 * The billed number of mailboxes and the service's own count stay the same (BIL-08). Called
 * when an email line's quantity changes; the service side goes through UpdateService.
 */
class SetMailboxCount
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    public function handle(?Service $service, int $count, ?User $actor = null): void
    {
        if ($service === null || $service->kind !== ServiceKind::Email) {
            return;
        }

        $details = $service->details ?? [];
        $previous = isset($details['mailbox_count']) ? (int) $details['mailbox_count'] : null;

        if ($previous === $count) {
            return;
        }

        $service->update(['details' => [...$details, 'mailbox_count' => $count]]);

        $this->timeline->record(ClientEventType::ServiceChanged, $service->client_id, $service, [
            'name' => $service->name,
            'changes' => ['mailbox_count' => [$previous, $count]],
        ], serviceId: $service->id, actor: $actor);
    }
}
