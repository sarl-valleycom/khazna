<?php

namespace App\Http\Controllers\Monitors;

use App\Actions\Monitors\EnsureDefaultMonitors;
use App\Actions\Monitors\RunMonitor;
use App\Enums\MonitorKind;
use App\Enums\MonitorStatus;
use App\Http\Controllers\Controller;
use App\Models\Monitor;
use App\Models\Service;
use App\Support\Monitors\BlockedHost;
use App\Support\Monitors\PublicHost;
use App\Support\Monitors\Runners\DnsRunner;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Editing, adding and checking a service's monitors (MON-01, MON-05). */
class MonitorController extends Controller
{
    private const ENDED = 'This service has ended: its monitors are no longer checked.';

    public function defaults(Service $service, EnsureDefaultMonitors $ensure): RedirectResponse
    {
        $this->authorize('update', $service);

        if (! $service->status->isLive()) {
            return back(303)->with('error', __(self::ENDED));
        }

        $created = $ensure->handle($service);

        return back(303)->with('success', $created === []
            ? __('No monitor to add: give the service its address first.')
            : trans_choice('{1} One monitor added.|[2,*] :count monitors added.', count($created)));
    }

    public function update(Request $request, Monitor $monitor, PublicHost $hosts): RedirectResponse
    {
        $service = $this->service($monitor);

        if (! $service->status->isLive()) {
            throw ValidationException::withMessages(['target' => __(self::ENDED)]);
        }

        $data = $request->validate([
            // An unchanged target is not checked again here: a monitor saved before the rule can
            // still be paused or slowed down. Every check still refuses a private address.
            'target' => $monitor->target === trim((string) $request->input('target'))
                ? ['required', 'string', 'max:255']
                : ['required', 'string', 'max:255', $this->publicTarget($monitor->kind, $hosts)],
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
        if (! $this->service($monitor)->status->isLive()) {
            return back(303)->with('error', __(self::ENDED));
        }

        $result = $run->handle($monitor);

        return back(303)->with('success', __('Checked: :status.', ['status' => mb_strtolower($result->status->label())]));
    }

    /**
     * A target anyone on the internet can reach, never one inside our own network: a check
     * reports what it found. The App Store listing is looked up by its bundle ID, not reached.
     */
    private function publicTarget(MonitorKind $kind, PublicHost $hosts): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($kind, $hosts): void {
            if ($kind === MonitorKind::AppStoreVersion || ! is_string($value)) {
                return;
            }

            $target = trim($value);
            $scheme = str_contains($target, '://') ? mb_strtolower((string) parse_url($target, PHP_URL_SCHEME)) : null;

            if ($kind === MonitorKind::Http && $scheme !== null && ! in_array($scheme, ['http', 'https'], true)) {
                $fail(__('Enter a web address starting with https:// or http://.'));

                return;
            }

            $host = parse_url($scheme !== null ? $target : 'https://'.$target, PHP_URL_HOST);

            try {
                // A name not found is let through: a new site may not answer yet, and the
                // check says so. It is looked up again before every check.
                $hosts->addresses(is_string($host) && $host !== '' ? $host : $target);
            } catch (BlockedHost) {
                $fail(__('Monitors only check public addresses: this one is private or local.'));
            }
        };
    }

    private function service(Monitor $monitor): Service
    {
        $service = Service::query()->find($monitor->service_id);
        abort_if($service === null, 404);
        $this->authorize('update', $service);

        return $service;
    }
}
