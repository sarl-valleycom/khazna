<?php

namespace App\Actions\Monitors;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\DeadlineKind;
use App\Enums\DeadlineRecurs;
use App\Enums\DeadlineSource;
use App\Enums\DeadlineStatus;
use App\Enums\MonitorKind;
use App\Enums\MonitorStatus;
use App\Enums\NotificationType;
use App\Models\Monitor;
use App\Models\MonitorResult;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Models\Setting;
use App\Support\AlgerianDate;
use App\Support\Monitors\CheckResult;
use App\Support\Monitors\MonitorRunner;
use App\Support\Monitors\Probe;
use App\Support\Monitors\Runners\AppStoreRunner;
use App\Support\Monitors\Runners\DnsRunner;
use App\Support\Monitors\Runners\HttpRunner;
use App\Support\Monitors\Runners\RdapRunner;
use App\Support\Monitors\Runners\SslRunner;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs one check and keeps its result (MON-03): down after two failures in a row, back up
 * after one success. Only a change of status writes a timeline event and notifies, never a
 * single check. A new monitor stays quiet for its first days (MON-07): its events are written,
 * nobody is notified.
 */
class RunMonitor
{
    public const FAILURES_BEFORE_DOWN = 2;

    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly Notifier $notifier,
    ) {}

    public function handle(Monitor $monitor): MonitorResult
    {
        try {
            $check = $this->runner($monitor->kind)->run($monitor);
        } catch (Throwable $exception) {
            // The error itself goes to the log; the page says what it means.
            report($exception);
            $check = CheckResult::down(str_contains($exception->getMessage(), 'cURL error') ? Probe::reason($exception->getMessage()) : __('The check failed'));
        }

        return DB::transaction(function () use ($monitor, $check): MonitorResult {
            $monitor = Monitor::query()->with('service')->lockForUpdate()->findOrFail($monitor->id);
            $now = AlgerianDate::now();

            $result = MonitorResult::query()->create([
                'monitor_id' => $monitor->id,
                'checked_at' => $now->utc(),
                'status' => $check->status,
                'latency_ms' => $check->latencyMs,
                'value' => $check->value,
            ]);

            $previous = $monitor->status;
            $failures = $check->status === MonitorStatus::Down ? $monitor->consecutive_failures + 1 : 0;
            $next = match (true) {
                $check->status !== MonitorStatus::Down => $check->status,
                $failures >= self::FAILURES_BEFORE_DOWN => MonitorStatus::Down,
                default => $previous,
            };

            // DNS: the first answer is what we expect from then on.
            if (in_array($monitor->kind, [MonitorKind::DnsMx, MonitorKind::DnsA], true)
                && ($monitor->expected === null || $monitor->expected === [])
                && $check->status === MonitorStatus::Up) {
                $monitor->expected = $check->value['found'] ?? null;
            }

            $monitor->fill([
                'status' => $next,
                'consecutive_failures' => $failures,
                'last_checked_at' => $now->utc(),
                'next_check_at' => $now->utc()->addMinutes($monitor->interval_minutes),
                'last_value' => $check->value,
            ]);

            if ($next !== $previous) {
                $monitor->last_changed_at = $now->utc();
            }

            $monitor->save();

            $service = $monitor->service;

            if ($service !== null) {
                $this->apply($monitor, $service, $check);

                if ($next !== $previous) {
                    $this->changed($monitor, $service, $previous, $next, $check);
                }
            }

            return $result;
        });
    }

    private function runner(MonitorKind $kind): MonitorRunner
    {
        return app(match ($kind) {
            MonitorKind::Http => HttpRunner::class,
            MonitorKind::Ssl => SslRunner::class,
            MonitorKind::DnsMx, MonitorKind::DnsA => DnsRunner::class,
            MonitorKind::RdapExpiry => RdapRunner::class,
            MonitorKind::AppStoreVersion => AppStoreRunner::class,
        });
    }

    /** What a check teaches about the service: its certificate's date, its App Store version. */
    private function apply(Monitor $monitor, Service $service, CheckResult $check): void
    {
        if ($monitor->kind === MonitorKind::Ssl && is_string($check->value['expires_on'] ?? null)) {
            $this->syncCertificate($service, $check->value['expires_on']);
        }

        if ($monitor->kind === MonitorKind::AppStoreVersion && $check->status === MonitorStatus::Up) {
            $details = is_array($service->details) ? $service->details : [];
            $update = array_filter([
                'current_version' => $check->value['version'] ?? null,
                'last_release_on' => $check->value['released_on'] ?? null,
                'app_store_url' => ($details['app_store_url'] ?? null) === null ? ($check->value['url'] ?? null) : null,
            ], fn (mixed $value): bool => is_string($value));

            if (array_intersect_assoc($update, $details) !== $update) {
                $service->forceFill(['details' => [...$details, ...$update]])->save();
            }
        }
    }

    /** The certificate's expiry is a deadline kept by the monitor (MON-02). */
    private function syncCertificate(Service $service, string $expiresOn): void
    {
        $deadline = ServiceDeadline::query()
            ->where('service_id', $service->id)
            ->where('kind', DeadlineKind::SslExpiry->value)
            ->pending()
            ->lockForUpdate()
            ->first();

        if ($deadline === null) {
            // This certificate's deadline was already handled or dismissed: it stays settled.
            $settled = ServiceDeadline::query()
                ->where('service_id', $service->id)
                ->where('kind', DeadlineKind::SslExpiry->value)
                ->whereIn('status', [DeadlineStatus::Handled->value, DeadlineStatus::Dismissed->value])
                ->whereDate('due_on', $expiresOn)
                ->exists();

            if ($settled) {
                return;
            }

            ServiceDeadline::query()->create([
                'service_id' => $service->id,
                'kind' => DeadlineKind::SslExpiry,
                'label' => DeadlineKind::SslExpiry->label(),
                'due_on' => $expiresOn,
                'recurs' => DeadlineRecurs::None,
                'source' => DeadlineSource::Monitor,
                'status' => $expiresOn < AlgerianDate::todayString() ? DeadlineStatus::Missed : DeadlineStatus::Open,
            ]);

            return;
        }

        if ($deadline->due_on->toDateString() === $expiresOn) {
            return;
        }

        // A renewed certificate: the old deadline is done, the new date is the next one.
        if ($expiresOn > $deadline->due_on->toDateString()) {
            $next = ServiceDeadline::query()->create([
                'service_id' => $service->id,
                'kind' => DeadlineKind::SslExpiry,
                'label' => $deadline->label,
                'due_on' => $expiresOn,
                'recurs' => $deadline->recurs,
                'source' => DeadlineSource::Monitor,
                'status' => DeadlineStatus::Open,
                'assigned_to' => $deadline->assigned_to,
            ]);
            $deadline->forceFill([
                'status' => DeadlineStatus::Handled,
                'handled_on' => AlgerianDate::todayString(),
                'handled_note' => __('Certificate renewed, seen by the monitor.'),
                'next_deadline_id' => $next->id,
            ])->save();

            return;
        }

        $deadline->forceFill(['due_on' => $expiresOn])->save();
    }

    private function changed(Monitor $monitor, Service $service, MonitorStatus $previous, MonitorStatus $next, CheckResult $check): void
    {
        $movedAway = $next === MonitorStatus::Warning && in_array($monitor->kind, [MonitorKind::DnsMx, MonitorKind::DnsA], true);

        $type = match (true) {
            $next === MonitorStatus::Down => ClientEventType::MonitorDown,
            $previous === MonitorStatus::Down => ClientEventType::MonitorRecovered,
            $movedAway => ClientEventType::MonitorMovedAway,
            default => null,
        };

        if ($type === null) {
            return;
        }

        $this->timeline->record($type, $service->client_id, $monitor, array_filter([
            'name' => $service->name,
            'monitor' => $monitor->kind->label(),
            'kind' => $monitor->kind->value,
            'detail' => $type === ClientEventType::MonitorDown ? $check->detail : null,
            'found' => $movedAway ? ($check->value['found'] ?? []) : null,
        ], fn (mixed $value): bool => $value !== null), serviceId: $service->id);

        if ($this->quiet($monitor)) {
            return;
        }

        $title = match ($type) {
            ClientEventType::MonitorDown => __(':service is down', ['service' => $service->name]),
            ClientEventType::MonitorRecovered => __(':service is back up', ['service' => $service->name]),
            default => __(':service may have moved away', ['service' => $service->name]),
        };

        $this->notifier->send(
            [$service->assigned_to, ...$this->notifier->owners()],
            NotificationType::Monitor,
            'monitor:'.$monitor->id.':'.$next->value.':'.$monitor->last_changed_at?->getTimestamp(),
            route('services.show', $service, false).'?tab=monitors',
            $title,
            $monitor->kind->label().($check->detail !== null ? ': '.$check->detail : ''),
        );
    }

    private function quiet(Monitor $monitor): bool
    {
        $days = (int) Setting::current(Setting::MONITOR_QUIET_DAYS, '7');

        return $days > 0 && $monitor->created_at !== null && $monitor->created_at->gt(AlgerianDate::now()->subDays($days));
    }
}
