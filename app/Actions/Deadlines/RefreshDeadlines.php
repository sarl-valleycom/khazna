<?php

namespace App\Actions\Deadlines;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DatePrecision;
use App\Enums\DeadlineKind;
use App\Enums\DeadlineRecurs;
use App\Enums\DeadlineSource;
use App\Enums\DeadlineStatus;
use App\Enums\NotificationType;
use App\Enums\ServiceKind;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Support\AlgerianDate;
use App\Support\Deadlines\DefaultDeadlines;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The nightly pass over deadlines (DL-06): a date passed unhandled becomes missed (a key
 * moment, told to whoever answers for it and to the owner), every live Android app has its
 * Google Play target API deadline (DL-03), and deadlines 30 and 7 days away are announced
 * once each (NTF-02). Safe to run more than once a day.
 */
class RefreshDeadlines
{
    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly Notifier $notifier,
    ) {}

    /** @return array{missed: int, created: int, notified: int} */
    public function handle(?CarbonImmutable $today = null): array
    {
        $today ??= AlgerianDate::today();

        return [
            'missed' => $this->markMissed($today),
            'created' => $this->targetApi($today),
            'notified' => $this->announce($today),
        ];
    }

    private function markMissed(CarbonImmutable $today): int
    {
        $missed = 0;

        ServiceDeadline::query()
            ->where('status', DeadlineStatus::Open->value)
            ->whereDate('due_on', '<', $today->toDateString())
            ->ofLiveServices()
            ->with('service')
            ->orderBy('id')
            ->get()
            ->each(function (ServiceDeadline $deadline) use (&$missed): void {
                DB::transaction(function () use ($deadline, &$missed): void {
                    $deadline->forceFill(['status' => DeadlineStatus::Missed])->save();
                    $service = $deadline->service;

                    $this->timeline->record(ClientEventType::DeadlineMissed, $service?->client_id, $deadline, [
                        'label' => $deadline->label,
                        'name' => $service?->name,
                        'due_on' => $deadline->due_on->toDateString(),
                    ], occurredAt: $deadline->due_on->addDay()->startOfDay(), precision: DatePrecision::Day, serviceId: $deadline->service_id, dedupeKey: 'deadline.missed:'.$deadline->id.':'.$deadline->due_on->toDateString());

                    $this->notifier->send(
                        [$deadline->responsibleId(), ...$this->notifier->owners()],
                        NotificationType::DeadlineMissed,
                        // The date is in the key: a deadline moved to a new date is told about again.
                        'deadline:'.$deadline->id.':'.$deadline->due_on->toDateString().':missed',
                        route('services.show', $deadline->service_id, false),
                        __(':label of :service was missed', ['label' => $deadline->label, 'service' => $service->name ?? '']),
                        __('It was due on :date and nobody marked it handled.', ['date' => $deadline->due_on->format('d M Y')]),
                    );

                    $missed++;
                });
            });

        return $missed;
    }

    private function targetApi(CarbonImmutable $today): int
    {
        $date = DefaultDeadlines::targetApiDate($today);
        $created = 0;

        Service::query()
            ->where('kind', ServiceKind::AndroidApp->value)
            ->where('status', ServiceStatus::Active->value)
            ->whereHas('client')
            ->whereDoesntHave('deadlines', fn ($query) => $query->where('kind', DeadlineKind::StoreTargetApi->value)->pending())
            // Handled or dismissed for this date ("the client handles it"): settled until the next one.
            ->whereDoesntHave('deadlines', fn ($query) => $query->where('kind', DeadlineKind::StoreTargetApi->value)
                ->whereIn('status', [DeadlineStatus::Handled->value, DeadlineStatus::Dismissed->value])
                ->whereDate('due_on', '>=', $date->toDateString()))
            ->orderBy('id')
            ->get()
            ->each(function (Service $service) use ($date, &$created): void {
                ServiceDeadline::query()->create([
                    'service_id' => $service->id,
                    'kind' => DeadlineKind::StoreTargetApi,
                    'label' => DeadlineKind::StoreTargetApi->label(),
                    'due_on' => $date->toDateString(),
                    'recurs' => DeadlineRecurs::Yearly,
                    'source' => DeadlineSource::Manual,
                    'status' => DeadlineStatus::Open,
                ]);
                $created++;
            });

        return $created;
    }

    private function announce(CarbonImmutable $today): int
    {
        $sent = 0;

        ServiceDeadline::query()
            ->where('status', DeadlineStatus::Open->value)
            ->whereDate('due_on', '>=', $today->toDateString())
            ->whereDate('due_on', '<=', $today->addDays(30)->toDateString())
            ->ofLiveServices()
            ->with('service')
            ->orderBy('due_on')
            ->get()
            ->each(function (ServiceDeadline $deadline) use ($today, &$sent): void {
                $days = AlgerianDate::daysBetween($today, $deadline->due_on);
                $stage = $days <= 7 ? '7d' : '30d';
                $responsible = $deadline->responsibleId();

                $sent += $this->notifier->send(
                    $responsible !== null ? [$responsible] : $this->notifier->owners(),
                    NotificationType::DeadlineSoon,
                    'deadline:'.$deadline->id.':'.$deadline->due_on->toDateString().':'.$stage,
                    route('services.show', $deadline->service_id, false),
                    __(':label of :service on :date', ['label' => $deadline->label, 'service' => $deadline->service->name ?? '', 'date' => $deadline->due_on->format('d M Y')]),
                    $days === 0 ? __('Today.') : trans_choice('{1} Tomorrow.|[2,*] In :count days.', $days),
                );
            });

        return $sent;
    }
}
