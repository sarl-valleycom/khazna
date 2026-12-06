<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What Khazna tells people about (NTF-02). Each type is shown in the bell and in the daily
 * digest unless the person turned it off (NTF-03), and only to people with its capability.
 */
#[TypeScript]
enum NotificationType: string
{
    case Renewal = 'renewal';
    case DeadlineSoon = 'deadline_soon';
    case DeadlineMissed = 'deadline_missed';
    case Monitor = 'monitor';
    case FollowUp = 'follow_up';
    case DueOverdue = 'due_overdue';
    case Suspension = 'suspension';
    case ServiceResume = 'service_resume';
    case RotationDue = 'rotation_due';
    case VaultOffboarding = 'vault_offboarding';
    case CheckInPaused = 'check_in_paused';

    public function label(): string
    {
        return match ($this) {
            self::Renewal => 'Renewals to contact',
            self::DeadlineSoon => 'Deadlines coming up',
            self::DeadlineMissed => 'Missed deadlines',
            self::Monitor => 'Monitors',
            self::FollowUp => 'Follow-ups',
            self::DueOverdue => 'Overdue dues',
            self::Suspension => 'Suspension proposals',
            self::ServiceResume => 'Services to resume',
            self::RotationDue => 'Secrets to change',
            self::VaultOffboarding => 'Vault offboarding',
            self::CheckInPaused => 'Check-in paused',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Renewal => 'A renewal reached a step of the notice ladder.',
            self::DeadlineSoon => 'A deadline you answer for is 30 or 7 days away.',
            self::DeadlineMissed => 'A deadline passed without being handled.',
            self::Monitor => 'A monitor went down, came back, or found the client moved away.',
            self::FollowUp => 'A follow-up of yours is due.',
            self::DueOverdue => 'A client due passed its date unpaid.',
            self::Suspension => 'A service could be suspended for non-payment.',
            self::ServiceResume => 'A suspended service was paid for and can be resumed.',
            self::RotationDue => 'A credential\'s secret is due to be changed.',
            self::VaultOffboarding => 'Someone lost vault access: the secrets they saw, to change.',
            self::CheckInPaused => 'Too many wrong attendance codes paused check-in for everyone.',
        };
    }

    /** Who may receive it at all. */
    public function capability(): Capability
    {
        return match ($this) {
            self::Renewal, self::Suspension => Capability::BillingView,
            self::DueOverdue => Capability::BillingManage,
            self::DeadlineSoon, self::DeadlineMissed, self::Monitor, self::ServiceResume => Capability::ServicesView,
            self::FollowUp => Capability::ClientsView,
            self::RotationDue => Capability::VaultUse,
            self::VaultOffboarding => Capability::VaultAudit,
            self::CheckInPaused => Capability::TeamManage,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
