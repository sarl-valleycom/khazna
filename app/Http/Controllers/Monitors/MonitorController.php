<?php

namespace App\Http\Controllers\Monitors;

use App\Actions\Monitors\EnsureDefaultMonitors;
use App\Actions\Monitors\RunMonitor;
use App\Enums\MonitorKind;
use App\Enums\MonitorStatus;
use App\Http\Controllers\Controller;
use App\Models\Monitor;
use App\Models\Service;
use App\Support\Monitors\Runners\DnsRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Editing, adding and checking a service's monitors (MON-01, MON-05). */
class MonitorController extends Controller
{
    public function defaults(Service $service, EnsureDefaultMonitors $ensure): RedirectResponse
    {
        $this->authorize('update', $service);

        $created = $ensure->handle($service);

        return back(303)->with('success', $created === []
            ? __('No monitor to add: give the service its address first.')
            : trans_choice('{1} One monitor added.|[2,*] :count monitors added.', count($created)));
    }

    public function update(Request $request, Monitor $monitor): RedirectResponse
    {
        $service = $this->service($monitor);

        $data = $request->validate([
            'target' => ['required', 'string', 'max:255'],
            'expected' => ['nullable', 'string', 'max:2000'],
            'interval_minutes' => ['required', 'integer', Rule::in([1, 5, 15, 30, 60, 180, 360, 720, 1440])],
            'enabled' => ['required', 'boolean'],
        ]);

        $expected = null;

        if (in_array($monitor->kind, [MonitorKind::DnsMx, MonitorKind::DnsA], true)) {
            $lines = preg_split('/[\s,]+/', (string) ($data['expected'] ?? '')) ?: [];
            $expected = DnsRunner::normalize(array_values(array_filter($lines, fn (string $line): bool => $line !== '')));
        }

        $changedTarget = $monitor->target !== trim($data['target']);
        $current = is_array($monitor->expected) ? DnsRunner::normalize(array_values(array_map('strval', $monitor->expected))) : [];

        $monitor->fill([
            'target' => trim($data['target']),
            'interval_minutes' => (int) $data['interval_minutes'],
            'enabled' => (bool) $data['enabled'],
        ]);

        if ($expected !== null) {
            // A new address with the old records left as they were: they belonged to the old
            // address, so the new one's first good answer is learned instead (no false alarm).
            $monitor->expected = $expected === [] || ($changedTarget && $expected === $current) ? null : $expected;
        }

        // A new address starts over: its first checks say where it stands, soon.
        if ($changedTarget) {
            $monitor->forceFill(['status' => MonitorStatus::Unknown, 'consecutive_failures' => 0, 'last_checked_at' => null, 'next_check_at' => null]);
        } elseif ($monitor->isDirty('interval_minutes')) {
            $monitor->next_check_at = $monitor->last_checked_at?->addMinutes($monitor->interval_minutes);
        }

        $monitor->save();

        return to_route('services.show', ['service' => $service, 'tab' => 'monitors'], 303)->with('success', __('Monitor saved.'));
    }

    public function check(Monitor $monitor, RunMonitor $run): RedirectResponse
    {
        $this->service($monitor);

        $result = $run->handle($monitor);

        return back(303)->with('success', __('Checked: :status.', ['status' => mb_strtolower($result->status->label())]));
    }

    private function service(Monitor $monitor): Service
    {
        $service = Service::query()->find($monitor->service_id);
        abort_if($service === null, 404);
        $this->authorize('update', $service);

        return $service;
    }
}
