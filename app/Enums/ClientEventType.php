<?php

namespace App\Enums;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Every kind of thing that can happen in a client relationship. The type alone decides its
 * category, who may see it and how important it is; callers only supply the facts.
 *
 * Summaries are written once, when the event is recorded, so history reads the same even
 * after the code changes. A summary of an event every role can see never contains an
 * amount: amounts stay in the payload (`*_cents`), which is filtered per viewer.
 */
#[TypeScript]
enum ClientEventType: string
{
    // Relationship
    case ClientAdded = 'client.added';
    case ClientUpdated = 'client.updated';
    case ClientLifecycleChanged = 'client.lifecycle_changed';
    case HistoryMilestone = 'history.milestone';
    case ContactAdded = 'contact.added';
    case ContactUpdated = 'contact.updated';
    case ContactLeft = 'contact.left';
    case FileAttached = 'file.attached';

    // Notes and communication
    case NoteAdded = 'note.added';
    case DecisionRecorded = 'decision.recorded';
    case WarningAdded = 'warning.added';
    case InteractionLogged = 'interaction.logged';
    case FollowUpCompleted = 'follow_up.completed';
    case ReminderSent = 'reminder.sent';

    // Billing
    case ContractCreated = 'contract.created';
    case ContractAmended = 'contract.amended';
    case ContractStatusChanged = 'contract.status_changed';
    case DueCreated = 'due.created';
    case DuePostponed = 'due.postponed';
    case DueCanceled = 'due.canceled';
    case DueOverdue = 'due.overdue';
    case PaymentRecorded = 'payment.recorded';
    case PaymentReversed = 'payment.reversed';
    case PastPaymentsImported = 'history.payments_imported';
    case MilestoneDelivered = 'milestone.delivered';
    case MilestoneRequested = 'milestone.requested';
    case DueAdjusted = 'due.adjusted';

    // Services
    case ServiceOrdered = 'service.ordered';
    case ServiceStarted = 'service.started';
    case ServiceActivated = 'service.activated';
    case ServiceSuspended = 'service.suspended';
    case ServiceResumed = 'service.resumed';
    case ServiceEnded = 'service.ended';
    case ServiceReactivated = 'service.reactivated';
    case ServiceReplaced = 'service.replaced';
    case ServiceChanged = 'service.changed';
    case ServiceAssigned = 'service.assigned';

    // Renewals (07)
    case RenewalNotified = 'renewal.notified';
    case RenewalConfirmed = 'renewal.confirmed';
    case RenewalDeclined = 'renewal.declined';
    case RenewalPaid = 'renewal.paid';

    // Deadlines and monitors (07)
    case DeadlineHandled = 'deadline.handled';
    case DeadlineMissed = 'deadline.missed';
    case MonitorDown = 'monitor.down';
    case MonitorRecovered = 'monitor.recovered';
    case MonitorMovedAway = 'monitor.moved_away';

    // Vault (08): seen only by people with vault access. Reveals are in the access log, not here.
    case CredentialAdded = 'credential.added';
    case CredentialRotated = 'credential.rotated';
    case CredentialRemoved = 'credential.removed';

    public function category(): EventCategory
    {
        return match ($this) {
            self::ClientAdded, self::ClientUpdated, self::ClientLifecycleChanged, self::HistoryMilestone,
            self::ContactAdded, self::ContactUpdated, self::ContactLeft, self::FileAttached => EventCategory::Relationship,
            self::NoteAdded, self::DecisionRecorded, self::WarningAdded => EventCategory::Internal,
            self::InteractionLogged, self::FollowUpCompleted, self::ReminderSent => EventCategory::Communication,
            self::MilestoneDelivered, self::ServiceOrdered, self::ServiceStarted, self::ServiceActivated,
            self::ServiceSuspended, self::ServiceResumed, self::ServiceEnded, self::ServiceReactivated,
            self::ServiceReplaced, self::ServiceChanged, self::ServiceAssigned => EventCategory::Service,
            self::ContractCreated, self::ContractAmended, self::ContractStatusChanged, self::DueCreated,
            self::DuePostponed, self::DueCanceled, self::DueOverdue, self::PaymentRecorded,
            self::PaymentReversed, self::PastPaymentsImported, self::MilestoneRequested, self::DueAdjusted,
            self::RenewalPaid => EventCategory::Billing,
            self::RenewalNotified, self::RenewalConfirmed, self::RenewalDeclined => EventCategory::Commercial,
            self::DeadlineHandled, self::DeadlineMissed, self::MonitorDown, self::MonitorRecovered,
            self::MonitorMovedAway, self::CredentialAdded, self::CredentialRotated,
            self::CredentialRemoved => EventCategory::Technical,
        };
    }

    /**
     * Events about money exist only for people who see money. A paid renewal is billing news
     * that everyone may read: its summary says until when, never how much.
     */
    public function audience(): EventAudience
    {
        return match (true) {
            $this === self::RenewalPaid => EventAudience::General,
            in_array($this, [self::CredentialAdded, self::CredentialRotated, self::CredentialRemoved], true) => EventAudience::Vault,
            $this->category() === EventCategory::Billing, $this === self::ReminderSent => EventAudience::Billing,
            default => EventAudience::General,
        };
    }

    /** 1 detail, 2 normal, 3 key moment. */
    public function importance(): int
    {
        return match ($this) {
            self::ClientLifecycleChanged, self::HistoryMilestone, self::DecisionRecorded,
            self::ServiceActivated, self::ServiceEnded, self::ServiceReactivated, self::ServiceReplaced,
            self::RenewalDeclined, self::DeadlineMissed, self::MonitorMovedAway => 3,
            self::ClientAdded, self::ContactLeft, self::WarningAdded, self::InteractionLogged,
            self::ContractCreated, self::ContractAmended, self::ContractStatusChanged, self::DueOverdue,
            self::PaymentRecorded, self::PaymentReversed, self::MilestoneDelivered,
            self::ServiceOrdered, self::ServiceSuspended, self::ServiceResumed,
            self::RenewalConfirmed, self::RenewalPaid, self::DeadlineHandled, self::MonitorDown => 2,
            default => 1,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ClientAdded => 'Client added',
            self::ClientUpdated => 'Profile updated',
            self::ClientLifecycleChanged => 'Status changed',
            self::HistoryMilestone => 'Past event',
            self::ContactAdded => 'Contact added',
            self::ContactUpdated => 'Contact updated',
            self::ContactLeft => 'Contact left',
            self::FileAttached => 'File added',
            self::NoteAdded => 'Note',
            self::DecisionRecorded => 'Decision',
            self::WarningAdded => 'Warning',
            self::InteractionLogged => 'Interaction',
            self::FollowUpCompleted => 'Follow-up done',
            self::ReminderSent => 'Reminder sent',
            self::ContractCreated => 'Contract created',
            self::ContractAmended => 'Contract changed',
            self::ContractStatusChanged => 'Contract status',
            self::DueCreated => 'Due created',
            self::DuePostponed => 'Due postponed',
            self::DueCanceled => 'Due canceled',
            self::DueOverdue => 'Due overdue',
            self::PaymentRecorded => 'Payment',
            self::PaymentReversed => 'Payment reversed',
            self::PastPaymentsImported => 'Past payments',
            self::MilestoneDelivered => 'Delivered',
            self::MilestoneRequested => 'Milestone payment requested',
            self::DueAdjusted => 'Due adjusted',
            self::ServiceOrdered => 'Service added',
            self::ServiceStarted => 'Work started',
            self::ServiceActivated => 'Service live',
            self::ServiceSuspended => 'Service suspended',
            self::ServiceResumed => 'Service resumed',
            self::ServiceEnded => 'Service ended',
            self::ServiceReactivated => 'Service reactivated',
            self::ServiceReplaced => 'Service replaced',
            self::ServiceChanged => 'Service changed',
            self::ServiceAssigned => 'Service assigned',
            self::RenewalNotified => 'Renewal announced',
            self::RenewalConfirmed => 'Renewal confirmed',
            self::RenewalDeclined => 'Renewal declined',
            self::RenewalPaid => 'Renewal paid',
            self::DeadlineHandled => 'Deadline handled',
            self::DeadlineMissed => 'Deadline missed',
            self::MonitorDown => 'Monitor down',
            self::MonitorRecovered => 'Monitor recovered',
            self::MonitorMovedAway => 'Moved away',
            self::CredentialAdded => 'Credential added',
            self::CredentialRotated => 'Secret changed',
            self::CredentialRemoved => 'Credential removed',
        };
    }

    /**
     * The sentence shown on the timeline, from the event's facts.
     *
     * @param  array<string, mixed>  $p
     */
    public function summary(array $p): string
    {
        $text = match ($this) {
            self::ClientAdded => ($p['imported'] ?? false) ? 'Added to Khazna from a client import' : 'Added to Khazna',
            self::ClientUpdated => 'Profile updated: '.self::fieldList($p['fields'] ?? []),
            self::ClientLifecycleChanged => match ($p['to'] ?? null) {
                'active' => ($p['from'] ?? null) === 'former' ? 'Became a client again' : 'Became an active client',
                'former' => 'Became a former client: nothing is running any more',
                default => 'Back to prospect',
            },
            self::HistoryMilestone => self::text($p['title'] ?? 'Past event'),
            self::ContactAdded => 'Contact added: '.self::text($p['name'] ?? '').self::suffix($p['job_title'] ?? null),
            self::ContactUpdated => 'Contact updated: '.self::text($p['name'] ?? ''),
            self::ContactLeft => self::text($p['name'] ?? 'A contact').' left the company',
            self::FileAttached => 'File added: '.self::text($p['name'] ?? ''),
            self::NoteAdded => (($p['runbook'] ?? false) ? 'Runbook' : 'Note').(isset($p['service']) ? ' on '.self::text($p['service']) : '').': '.self::text($p['excerpt'] ?? ''),
            self::DecisionRecorded => 'Decision: '.self::text($p['excerpt'] ?? ''),
            self::WarningAdded => 'Warning: '.self::text($p['excerpt'] ?? ''),
            self::InteractionLogged => self::interaction($p),
            self::FollowUpCompleted => 'Follow-up done: '.self::text($p['summary'] ?? ''),
            self::ReminderSent => 'Payment reminder sent by '.self::text($p['channel'] ?? 'WhatsApp').' for the due of '.self::date($p['due_on'] ?? null).' ('.self::money($p['amount_cents'] ?? null).')',
            self::ContractCreated => 'Contract created: '.self::text($p['type'] ?? '').', '.self::money($p['amount_cents'] ?? null).' '.self::text($p['cycle'] ?? '').' from '.self::date($p['starts_on'] ?? null),
            self::ContractAmended => 'Contract changed: '.self::amendment($p),
            self::ContractStatusChanged => 'Contract '.self::text($p['to'] ?? 'changed').self::reason($p['reason'] ?? null),
            self::DueCreated => 'Due of '.self::money($p['amount_cents'] ?? null).' '.(isset($p['due_on']) ? 'for '.self::date($p['due_on']) : 'on delivery'),
            self::DuePostponed => 'Due of '.self::date($p['from'] ?? null).' postponed to '.self::date($p['to'] ?? null).self::reason($p['reason'] ?? null),
            self::DueCanceled => (($p['count'] ?? 1) > 1
                ? $p['count'].' future dues canceled'
                : 'Due of '.self::date($p['due_on'] ?? null).' canceled ('.self::money($p['amount_cents'] ?? null).')').self::reason($p['reason'] ?? null),
            self::DueOverdue => 'Due of '.self::date($p['due_on'] ?? null).' is overdue: '.self::money($p['remaining_cents'] ?? null).' unpaid',
            self::PaymentRecorded => ($p['historical'] ?? false)
                ? 'Paid before Khazna: '.self::money($p['amount_cents'] ?? null).' (recorded as paid on '.self::date($p['paid_on'] ?? null).')'
                : 'Payment of '.self::money($p['amount_cents'] ?? null).' received ('.self::text($p['method'] ?? '').')',
            self::PaymentReversed => 'Payment of '.self::money($p['amount_cents'] ?? null).' reversed'.self::reason($p['reason'] ?? null),
            self::PastPaymentsImported => self::text((string) ($p['count'] ?? 0)).' past payments recorded, '.self::date($p['from'] ?? null).' to '.self::date($p['to'] ?? null).': '.self::money($p['total_cents'] ?? null),
            self::MilestoneDelivered => 'Delivered: '.self::text($p['label'] ?? ''),
            self::MilestoneRequested => 'Payment requested for milestone "'.self::text($p['label'] ?? '').'" ('.self::money($p['amount_cents'] ?? null).')',
            self::DueAdjusted => 'Due of '.self::date($p['due_on'] ?? null).' adjusted from '.self::money($p['from_cents'] ?? null).' to '.self::money($p['to_cents'] ?? null).self::reason($p['reason'] ?? null),
            self::ServiceOrdered => match (true) {
                ($p['split_from'] ?? null) !== null => 'Service recorded from an older subscription: '.self::service($p),
                ($p['status'] ?? null) === 'active' => 'Service added, already live: '.self::service($p),
                default => 'Service ordered: '.self::service($p),
            },
            self::ServiceStarted => 'Work started on '.self::service($p),
            self::ServiceActivated => self::service($p).' went live',
            self::ServiceSuspended => self::service($p).' suspended'.self::reason($p['reason'] ?? null),
            self::ServiceResumed => self::service($p).' resumed',
            self::ServiceEnded => self::service($p).' ended: '.self::text(ServiceEndReason::tryFrom((string) ($p['end_reason'] ?? ''))?->label() ?? 'no reason given').self::reason($p['reason'] ?? null),
            self::ServiceReactivated => self::service($p).' reactivated'.self::reason($p['reason'] ?? null),
            self::ServiceReplaced => self::service($p).' replaced by '.self::text($p['successor'] ?? 'a new service'),
            self::ServiceChanged => self::service($p).' changed: '.self::changes($p['changes'] ?? []),
            self::ServiceAssigned => ($p['to'] ?? null) !== null
                ? self::service($p).' assigned to '.self::text($p['to'])
                : self::service($p).' no longer assigned',
            self::RenewalNotified => 'Renewal of '.self::date($p['renewal_on'] ?? null).' announced to the client'.self::suffix($p['channel'] ?? null).self::reason($p['note'] ?? null),
            self::RenewalConfirmed => 'The client confirmed the renewal of '.self::date($p['renewal_on'] ?? null).self::reason($p['note'] ?? null),
            self::RenewalDeclined => 'The client will not renew ('.self::date($p['renewal_on'] ?? null).'): '
                .self::text(RenewalDeclineReason::tryFrom((string) ($p['reason'] ?? ''))?->label() ?? 'no reason given')
                .(is_string($p['note'] ?? null) && trim($p['note']) !== '' ? ' — '.self::text($p['note']) : '')
                .(isset($p['ends_on']) ? '. Services end on '.self::date($p['ends_on']) : ''),
            self::RenewalPaid => self::service($p).' renewed: paid through '.self::date($p['paid_through'] ?? null),
            self::DeadlineHandled => isset($p['until'])
                ? self::text($p['subject'] ?? 'Deadline').' '.self::text($p['phrase'] ?? 'handled').' until '.self::date($p['until']).self::reason($p['note'] ?? null)
                : self::text($p['label'] ?? 'Deadline').' of '.self::service($p).' handled'.self::reason($p['note'] ?? null),
            self::DeadlineMissed => self::text($p['label'] ?? 'Deadline').' of '.self::service($p).' passed on '.self::date($p['due_on'] ?? null).' without being handled',
            self::MonitorDown => self::service($p).': '.self::text($p['monitor'] ?? 'monitor').' is down'.self::suffix($p['detail'] ?? null),
            self::MonitorRecovered => self::service($p).': '.self::text($p['monitor'] ?? 'monitor').' is back up',
            self::MonitorMovedAway => self::service($p).': '.(($p['kind'] ?? null) === 'dns_mx' ? 'email (MX) now points to ' : 'the address now points to ')
                .self::text(implode(', ', array_map('strval', is_array($p['found'] ?? null) ? $p['found'] : [])) ?: 'nothing')
                .(($p['kind'] ?? null) === 'dns_mx' ? '. The client may have moved their email elsewhere' : '. The site may have moved elsewhere'),
            self::CredentialAdded => 'Credential added: '.self::credential($p),
            self::CredentialRotated => 'Secret changed: '.self::credential($p),
            self::CredentialRemoved => 'Credential removed: '.self::credential($p).(($p['handover'] ?? false) ? ' (handed over to the client)' : '').self::reason($p['note'] ?? null),
        };

        return mb_strimwidth($text, 0, 255, '…');
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @param  array<string, mixed>  $p */
    private static function interaction(array $p): string
    {
        $channel = InteractionChannel::tryFrom((string) ($p['channel'] ?? ''))?->label() ?? 'Contact';
        $inbound = ($p['direction'] ?? null) === InteractionDirection::Inbound->value;
        $who = isset($p['contact']) && $p['contact'] !== '' ? ($inbound ? ' from ' : ' with ').$p['contact'] : '';

        return $channel.($inbound ? ' (inbound)' : '').$who.': '.self::text($p['summary'] ?? '');
    }

    /**
     * "cPanel (Login) on Atlas hosting": what it is and where, never its secret.
     *
     * @param  array<string, mixed>  $p
     */
    private static function credential(array $p): string
    {
        $kind = CredentialKind::tryFrom((string) ($p['kind'] ?? ''))?->label();

        return self::text($p['label'] ?? 'credential')
            .($kind !== null ? ' ('.$kind.')' : '')
            .(isset($p['service']) ? ' on '.self::text($p['service']) : '');
    }

    /** @param  array<string, mixed>  $p */
    private static function service(array $p): string
    {
        return self::text($p['name'] ?? 'A service');
    }

    /**
     * The fields that changed, then the lines added, removed or changed.
     *
     * @param  array<string, mixed>  $p
     */
    private static function amendment(array $p): string
    {
        $parts = [];

        if (is_array($p['changes'] ?? null) && $p['changes'] !== []) {
            $parts[] = self::changes($p['changes']);
        }

        $lines = is_array($p['lines'] ?? null) ? $p['lines'] : [];

        foreach (['added' => 'added', 'removed' => 'removed', 'changed' => 'changed'] as $key => $verb) {
            $labels = array_values(array_filter(is_array($lines[$key] ?? null) ? $lines[$key] : [], 'is_string'));

            if ($labels !== []) {
                $parts[] = $verb.' '.implode(', ', array_map(self::text(...), $labels));
            }
        }

        return $parts === [] ? 'details' : implode('; ', $parts);
    }

    /** @param  array<int, string>|mixed  $fields */
    private static function fieldList(mixed $fields): string
    {
        $fields = is_array($fields) ? array_map(fn ($field): string => str_replace('_', ' ', (string) $field), $fields) : [];

        return $fields === [] ? 'details' : implode(', ', $fields);
    }

    /** @param  array<string, array{0: mixed, 1: mixed}>|mixed  $changes */
    private static function changes(mixed $changes): string
    {
        if (! is_array($changes) || $changes === []) {
            return 'details';
        }

        $parts = [];

        foreach ($changes as $field => $pair) {
            [$old, $new] = is_array($pair) ? array_values($pair) + [null, null] : [null, $pair];
            $format = fn (mixed $value): string => match (true) {
                str_ends_with((string) $field, '_cents') => self::money($value),
                str_ends_with((string) $field, '_on') => self::date($value),
                // auto_renew: (string) false is "" and (string) true is "1".
                is_bool($value) => $value ? 'yes' : 'no',
                default => self::text((string) ($value ?? 'none')),
            };
            $parts[] = str_replace(['_cents', '_on', '_'], ['', '', ' '], (string) $field).' '.$format($old).' → '.$format($new);
        }

        return implode(', ', $parts);
    }

    private static function money(mixed $cents): string
    {
        return is_numeric($cents) ? Money::fromCents((int) $cents)->format() : '—';
    }

    private static function date(mixed $date): string
    {
        if (! is_string($date) || $date === '') {
            return '—';
        }

        try {
            return CarbonImmutable::parse($date)->format('d M Y');
        } catch (\Throwable) {
            return $date;
        }
    }

    private static function text(mixed $value): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $value) ?? '');
    }

    private static function suffix(mixed $value): string
    {
        return is_string($value) && trim($value) !== '' ? ' ('.trim($value).')' : '';
    }

    private static function reason(mixed $reason): string
    {
        return is_string($reason) && trim($reason) !== '' ? ': '.self::text($reason) : '';
    }
}
