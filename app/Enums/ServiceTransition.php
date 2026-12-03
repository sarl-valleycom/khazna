<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The status actions on a service, each a move in the state machine of architecture 4.1. */
#[TypeScript]
enum ServiceTransition: string
{
    case Start = 'start';
    case Activate = 'activate';
    case Suspend = 'suspend';
    case Resume = 'resume';
    case End = 'end';
    case Reactivate = 'reactivate';

    public function label(): string
    {
        return match ($this) {
            self::Start => 'Start work',
            self::Activate => 'Mark as live',
            self::Suspend => 'Suspend',
            self::Resume => 'Resume',
            self::End => 'End',
            self::Reactivate => 'Reactivate',
        };
    }

    public function target(): ServiceStatus
    {
        return match ($this) {
            self::Start => ServiceStatus::InProgress,
            self::Activate, self::Resume, self::Reactivate => ServiceStatus::Active,
            self::Suspend => ServiceStatus::Suspended,
            self::End => ServiceStatus::Ended,
        };
    }

    /** The statuses this action starts from. */
    public function allowedFrom(ServiceStatus $from): bool
    {
        return match ($this) {
            self::Start => $from === ServiceStatus::Pending,
            self::Activate => in_array($from, [ServiceStatus::Pending, ServiceStatus::InProgress], true),
            self::Suspend => $from === ServiceStatus::Active,
            self::Resume => $from === ServiceStatus::Suspended,
            self::End => $from !== ServiceStatus::Ended,
            self::Reactivate => $from === ServiceStatus::Ended,
        };
    }

    /** Suspending and reactivating say why; ending says why with an end reason. */
    public function needsReason(): bool
    {
        return in_array($this, [self::Suspend, self::Reactivate], true);
    }

    public function event(): ClientEventType
    {
        return match ($this) {
            self::Start => ClientEventType::ServiceStarted,
            self::Activate => ClientEventType::ServiceActivated,
            self::Suspend => ClientEventType::ServiceSuspended,
            self::Resume => ClientEventType::ServiceResumed,
            self::End => ClientEventType::ServiceEnded,
            self::Reactivate => ClientEventType::ServiceReactivated,
        };
    }

    /** @return list<self> */
    public static function availableFrom(ServiceStatus $from): array
    {
        return array_values(array_filter(self::cases(), fn (self $transition): bool => $transition->allowedFrom($from)));
    }
}
