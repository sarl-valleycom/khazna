<?php

namespace App\Actions\Notifications;

use App\Enums\Capability;
use App\Enums\Direction;
use App\Enums\DueStatus;
use App\Enums\NotificationType;
use App\Models\Due;
use App\Models\Interaction;
use App\Models\Setting;
use App\Queries\RenewalQuery;
use App\Queries\SuspensionQuery;
use App\Support\AlgerianDate;
use App\Support\Money;
use App\Support\Notifications\NotificationPreferences;
use App\Support\Notifications\Notifier;
use App\Support\Renewals\Renewal;
use App\Support\Renewals\RenewalLadder;
use Carbon\CarbonImmutable;

/**
 * The morning's notifications that come from dates rather than from an action (NTF-02):
 * renewals at a ladder step, follow-ups due, dues that just became overdue, services that
 * could be suspended for non-payment. Each is sent once (by key), however often this runs.
 */
class CollectDailyNotifications
{
    public function __construct(
        private readonly Notifier $notifier,
        private readonly RenewalQuery $renewals,
        private readonly SuspensionQuery $suspensions,
    ) {}

    /** @return array<string, int> How many notifications of each type were sent. */
    public function handle(?CarbonImmutable $today = null): array
    {
        $today ??= AlgerianDate::today();

        return [
            NotificationType::Renewal->value => $this->renewals($today),
            NotificationType::FollowUp->value => $this->followUps($today),
            NotificationType::DueOverdue->value => $this->overdue($today),
            NotificationType::Suspension->value => $this->suspensions($today),
        ];
    }

    private function renewals(CarbonImmutable $today): int
    {
        $sent = 0;

        foreach ($this->notifier->withCapability(Capability::BillingView) as $user) {
            if (! NotificationPreferences::wants($user, NotificationType::Renewal)) {
                continue;
            }

            foreach ($this->renewals->toContactToday($user, $today) as $renewal) {
                /** @var Renewal $renewal */
                $sent += $this->notifier->send(
                    [$user],
                    NotificationType::Renewal,
                    'renewal:'.$renewal->contract->id.':'.$renewal->renewalOn->toDateString().':'.$renewal->step,
                    route('renewals.index', ['contact' => 1], false),
                    __('Contact :client about the renewal of :date', ['client' => $renewal->contract->client->name ?? '', 'date' => $renewal->renewalOn->format('d M Y')]),
                    $renewal->step !== null ? RenewalLadder::stepLabel($renewal->step).'.' : null,
                    __(':step: :amount.', [
                        'step' => $renewal->step !== null ? RenewalLadder::stepLabel($renewal->step) : '',
                        'amount' => $this->money($renewal->amountCents()),
                    ]),
                );
            }
        }

        return $sent;
    }

    private function followUps(CarbonImmutable $today): int
    {
        $sent = 0;

        Interaction::query()
            ->openFollowUps()
            ->whereHas('client')
            ->whereNotNull('follow_up_user_id')
            ->whereDate('follow_up_on', '<=', $today->toDateString())
            ->with('client:id,name')
            ->orderBy('id')
            ->get()
            ->each(function (Interaction $interaction) use (&$sent): void {
                $sent += $this->notifier->send(
                    [(int) $interaction->follow_up_user_id],
                    NotificationType::FollowUp,
                    'follow-up:'.$interaction->id,
                    route('follow-ups.index', [], false),
                    __('Follow up with :client', ['client' => $interaction->client->name ?? '']),
                    str((string) $interaction->summary)->limit(140)->toString(),
                );
            });

        return $sent;
    }

    /** Dues that passed their date this last week: older ones were known before this started. */
    private function overdue(CarbonImmutable $today): int
    {
        $managers = $this->notifier->withCapability(Capability::BillingManage);
        $sent = 0;

        if ($managers->isEmpty()) {
            return 0;
        }

        Due::query()
            ->where('direction', Direction::In->value)
            ->whereNotNull('client_id')
            ->whereHas('client')
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->whereDate('due_on', '<', $today->toDateString())
            ->whereDate('due_on', '>=', $today->subDays(7)->toDateString())
            ->with('client:id,name')
            ->orderBy('due_on')
            ->get()
            ->each(function (Due $due) use ($managers, &$sent): void {
                $sent += $this->notifier->send(
                    $managers,
                    NotificationType::DueOverdue,
                    'due:'.$due->id.':overdue',
                    route('dues.index', ['tab' => 'overdue'], false),
                    __(':client: the due of :date is overdue', ['client' => $due->client->name ?? '', 'date' => $due->due_on?->format('d M Y')]),
                    null,
                    __(':amount left to collect.', ['amount' => $this->money($due->remainingCents())]),
                );
            });

        return $sent;
    }

    private function suspensions(CarbonImmutable $today): int
    {
        $sent = 0;

        foreach ($this->suspensions->candidates($today) as $row) {
            $service = $row['service'];
            $due = $row['due'];

            $sent += $this->notifier->send(
                $this->notifier->owners(),
                NotificationType::Suspension,
                'suspension:'.$service->id.':due:'.$due->id,
                route('services.show', $service, false).'?suspend=non_payment',
                __(':service could be suspended for non-payment', ['service' => $service->name]),
                __(':client: the due of :date is :days days overdue.', ['client' => $service->client->name ?? '', 'date' => $due->due_on?->format('d M Y'), 'days' => $row['days']]),
                action: __('Suspend'),
            );
        }

        return $sent;
    }

    private function money(int $cents): string
    {
        return Money::fromCents($cents, 'DZD', (string) Setting::current(Setting::CURRENCY_LABEL, (string) config('khazna.currency_symbol')))->format();
    }
}
