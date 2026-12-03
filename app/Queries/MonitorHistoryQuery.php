<?php

namespace App\Queries;

use App\Data\ServiceMonitorData;
use App\Enums\MonitorStatus;
use App\Models\Monitor;
use App\Models\MonitorResult;
use App\Models\Service;
use App\Models\Setting;
use App\Support\AlgerianDate;

/** A service's monitors with their last 7 days and 30-day uptime (MON-05), in one query. */
class MonitorHistoryQuery
{
    /** @return list<ServiceMonitorData> */
    public function forService(Service $service, bool $canManage): array
    {
        $monitors = Monitor::query()->where('service_id', $service->id)->orderBy('id')->get();

        if ($monitors->isEmpty()) {
            return [];
        }

        $now = AlgerianDate::now();
        $since = $now->subDays(30)->startOfDay();
        $rows = MonitorResult::query()
            ->whereIn('monitor_id', $monitors->pluck('id')->all())
            ->where('checked_at', '>=', $since->utc())
            ->selectRaw('monitor_id, DATE(checked_at) AS day, status, COUNT(*) AS checks')
            ->groupBy('monitor_id', 'day', 'status')
            ->toBase()
            ->get();

        $quietDays = (int) Setting::current(Setting::MONITOR_QUIET_DAYS, '7');
        $week = [];

        for ($i = 6; $i >= 0; $i--) {
            $week[] = $now->subDays($i)->toDateString();
        }

        return array_values($monitors->map(function (Monitor $monitor) use ($rows, $week, $now, $quietDays, $canManage): ServiceMonitorData {
            $mine = $rows->where('monitor_id', $monitor->id);
            $isUp = fn (object $row): bool => in_array(data_get($row, 'status'), [MonitorStatus::Up->value, MonitorStatus::Warning->value], true);

            $total = (int) $mine->sum('checks');
            $up = (int) $mine->filter($isUp)->sum('checks');

            $days = array_map(fn (string $day): array => [
                'date' => $day,
                'up' => (int) $mine->where('day', $day)->filter($isUp)->sum('checks'),
                'total' => (int) $mine->where('day', $day)->sum('checks'),
            ], $week);

            return ServiceMonitorData::fromMonitor(
                $monitor,
                $days,
                $total > 0 ? round($up * 100 / $total, 2) : null,
                $quietDays > 0 && $monitor->created_at !== null && $monitor->created_at->gt($now->subDays($quietDays)),
                $canManage,
            );
        })->all());
    }
}
