<?php

namespace App\Support\Monitors\Runners;

use App\Models\Monitor;
use App\Support\Monitors\CheckResult;
use App\Support\Monitors\MonitorRunner;
use App\Support\Monitors\Probe;
use Illuminate\Http\Client\ConnectionException;

/** A website answers: GET, at most 3 redirects, 10 seconds. Under 400 is up (MON-02). */
class HttpRunner implements MonitorRunner
{
    public function run(Monitor $monitor): CheckResult
    {
        $started = hrtime(true);

        try {
            $response = Probe::http()->get($monitor->target);
        } catch (ConnectionException $exception) {
            return CheckResult::down(__('No answer: :reason', ['reason' => str($exception->getMessage())->limit(120)->toString()]));
        }

        $latency = (int) round((hrtime(true) - $started) / 1_000_000);
        $code = $response->status();

        return $code < 400
            ? CheckResult::up(['code' => $code], $latency)
            : CheckResult::down(__('Answered HTTP :code', ['code' => $code]), ['code' => $code], $latency);
    }
}
