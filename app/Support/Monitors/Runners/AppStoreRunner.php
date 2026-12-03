<?php

namespace App\Support\Monitors\Runners;

use App\Models\Monitor;
use App\Support\AlgerianDate;
use App\Support\Monitors\CheckResult;
use App\Support\Monitors\MonitorRunner;
use App\Support\Monitors\Probe;
use Illuminate\Http\Client\ConnectionException;

/** The public iTunes lookup by bundle id (MON-02). Not found means not on the store: down. */
class AppStoreRunner implements MonitorRunner
{
    public const LOOKUP_URL = 'https://itunes.apple.com/lookup';

    public function run(Monitor $monitor): CheckResult
    {
        try {
            $response = Probe::http()->acceptJson()->get(self::LOOKUP_URL, ['bundleId' => $monitor->target, 'country' => 'dz']);
        } catch (ConnectionException) {
            return CheckResult::down(__('The App Store did not answer'));
        }

        if (! $response->successful()) {
            return CheckResult::down(__('The App Store answered HTTP :code', ['code' => $response->status()]));
        }

        $app = $response->json('results.0');

        if ((int) $response->json('resultCount', 0) === 0 || ! is_array($app)) {
            return CheckResult::down(__('Not on the App Store'));
        }

        $released = is_string($app['currentVersionReleaseDate'] ?? null) ? AlgerianDate::toAlgiers($app['currentVersionReleaseDate'])->toDateString() : null;

        return CheckResult::up(array_filter([
            'version' => is_string($app['version'] ?? null) ? $app['version'] : null,
            'released_on' => $released,
            'url' => is_string($app['trackViewUrl'] ?? null) ? $app['trackViewUrl'] : null,
        ], fn (mixed $value): bool => $value !== null));
    }
}
