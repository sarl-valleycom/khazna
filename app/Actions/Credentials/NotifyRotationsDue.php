<?php

namespace App\Actions\Credentials;

use App\Enums\Capability;
use App\Enums\NotificationType;
use App\Models\Credential;
use App\Support\AlgerianDate;
use App\Support\Notifications\Notifier;
use App\Support\Vault\VaultRows;
use Carbon\CarbonImmutable;

/**
 * Tells people with vault access which secrets are due to be changed (VLT-13): once per
 * credential and due date, in the bell and the next digest.
 */
class NotifyRotationsDue
{
    public function __construct(private readonly Notifier $notifier) {}

    /** @return array{due: int, notified: int} */
    public function handle(?CarbonImmutable $today = null): array
    {
        $today ??= AlgerianDate::today();
        $recipients = $this->notifier->withCapability(Capability::VaultUse);
        $due = 0;
        $notified = 0;

        VaultRows::rotationDue($today)
            ->with(['client:id,name', 'service:id,name'])
            ->orderBy('id')
            ->chunkById(100, function ($credentials) use ($recipients, &$due, &$notified): void {
                /** @var Credential $credential */
                foreach ($credentials as $credential) {
                    $due++;
                    $dueOn = $credential->rotationDueOn();

                    $notified += $this->notifier->send(
                        $recipients,
                        NotificationType::RotationDue,
                        'rotation:'.$credential->id.':'.$dueOn?->toDateString(),
                        VaultRows::url($credential),
                        __('Change the secret of :label', ['label' => $credential->label]),
                        trim(($credential->client->name ?? '').($credential->service !== null ? ', '.$credential->service->name : '')
                            .'. '.__('Due on :date (every :days days).', [
                                'date' => $dueOn?->format('d M Y') ?? '—',
                                'days' => $credential->rotate_every_days,
                            ])),
                    );
                }
            });

        return ['due' => $due, 'notified' => $notified];
    }
}
