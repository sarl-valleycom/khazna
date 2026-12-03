<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ServiceEndReason: string
{
    case CanceledByClient = 'canceled_by_client';
    case NotRenewed = 'not_renewed';
    case NonPayment = 'non_payment';
    case MovedToCompetitor = 'moved_to_competitor';
    case Replaced = 'replaced';
    case ProjectCompleted = 'project_completed';
    case HandedOver = 'handed_over';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::CanceledByClient => 'Canceled by the client',
            self::NotRenewed => 'Not renewed',
            self::NonPayment => 'Not paid',
            self::MovedToCompetitor => 'Moved to a competitor',
            self::Replaced => 'Replaced by another service',
            self::ProjectCompleted => 'Project completed',
            self::HandedOver => 'Handed over to the client',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
