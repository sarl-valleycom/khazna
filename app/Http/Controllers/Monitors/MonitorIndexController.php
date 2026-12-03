<?php

namespace App\Http\Controllers\Monitors;

use App\Enums\Capability;
use App\Enums\MonitorStatus;
use App\Http\Controllers\Controller;
use App\Models\Monitor;
use App\Support\Today\MonitorRows;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every monitor on a live service, the ones not up first. */
class MonitorIndexController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($this->actor($request)->hasCapability(Capability::ServicesView), 403);

        $status = MonitorStatus::tryFrom((string) $request->query('tab'));

        $monitors = Monitor::query()
            ->active()
            ->when($status !== null, fn ($query) => $query->where('status', $status?->value))
            ->with('service.client:id,name')
            ->orderByRaw("CASE status WHEN 'down' THEN 0 WHEN 'warning' THEN 1 WHEN 'unknown' THEN 2 ELSE 3 END")
            ->orderBy('service_id')
            ->orderBy('id')
            ->limit(1000)
            ->get();

        return Inertia::render('monitors/Index', [
            'monitors' => $monitors->map(fn (Monitor $monitor): array => MonitorRows::row($monitor))->values()->all(),
            'status' => $status?->value,
            'counts' => collect(MonitorStatus::cases())->mapWithKeys(fn (MonitorStatus $case): array => [
                $case->value => Monitor::query()->active()->where('status', $case->value)->count(),
            ])->all(),
        ]);
    }
}
