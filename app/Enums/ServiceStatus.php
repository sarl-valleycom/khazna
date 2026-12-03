<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where a service stands (architecture 4.1). Every move goes through ChangeServiceStatus,
 * which checks it here, keeps the status history and writes one timeline event.
 */
#[TypeScript]
enum ServiceStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Active = 'active';
    case Suspended = 'suspended';
    case Ended = 'ended';

    public const VALUES_FOR_FILTER = ['pending', 'in_progress', 'active', 'suspended', 'ended'];

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Not started',
            self::InProgress => 'In progress',
            self::Active => 'Live',
            self::Suspended => 'Suspended',
            self::Ended => 'Ended',
        };
    }

    /** Everything but an ended service: it still counts for the client's lifecycle. */
    public function isLive(): bool
    {
        return $this !== self::Ended;
    }

    public function canTransitionTo(self $target): bool
    {
        return match ($target) {
            self::InProgress => $this === self::Pending,
            self::Active => in_array($this, [self::Pending, self::InProgress, self::Suspended, self::Ended], true),
            self::Suspended => $this === self::Active,
            self::Ended => $this !== self::Ended,
            self::Pending => false,
        };
    }

    /** @return list<string> */
    public static function liveValues(): array
    {
        return array_values(array_map(fn (self $status): string => $status->value, array_filter(self::cases(), fn (self $status): bool => $status->isLive())));
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
