<?php

namespace App\Support\Monitors\Runners;

use App\Models\Monitor;
use App\Support\Monitors\BlockedHost;
use App\Support\Monitors\CheckResult;
use App\Support\Monitors\MonitorRunner;
use App\Support\Monitors\Probe;
use App\Support\Monitors\PublicHost;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;

/**
 * A website answers: GET, at most 3 redirects, 10 seconds. Under 400 is up (MON-02). Only a
 * public address is fetched, and every redirect is checked the same way before it is followed:
 * a public site must not be able to send the check into our own network.
 */
class HttpRunner implements MonitorRunner
{
    public function __construct(private readonly PublicHost $hosts) {}

    public function run(Monitor $monitor): CheckResult
    {
        $url = str_contains($monitor->target, '://') ? $monitor->target : 'https://'.$monitor->target;
        $started = hrtime(true);

        for ($redirects = 0; ; $redirects++) {
            $parts = parse_url($url);
            $scheme = mb_strtolower((string) ($parts['scheme'] ?? ''));
            $host = PublicHost::ascii((string) ($parts['host'] ?? ''));

            if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
                return CheckResult::down(__('Not a valid web address'));
            }

            // Asked and pinned by the same (xn--) name, or cURL would look the name up itself.
            if (! mb_check_encoding((string) ($parts['host'] ?? ''), 'ASCII')) {
                try {
                    $url = (string) (new Uri($url))->withHost($host);
                } catch (InvalidArgumentException) {
                    return CheckResult::down(__('Not a valid web address'));
                }
            }

            try {
                $addresses = $this->hosts->addresses($host);
            } catch (BlockedHost $exception) {
                return CheckResult::down($exception->getMessage());
            }

            if ($addresses === []) {
                return CheckResult::down(__('Name not found'));
            }

            try {
                $response = Probe::pinned($host, (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)), $addresses)->get($url);
            } catch (ConnectionException $exception) {
                return CheckResult::down(Probe::reason($exception->getMessage()));
            }

            $location = $response->header('Location');

            if (! $response->redirect() || $location === '') {
                break;
            }

            if ($redirects >= Probe::MAX_REDIRECTS) {
                return CheckResult::down(__('Too many redirects'), ['code' => $response->status()]);
            }

            try {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));
            } catch (InvalidArgumentException) {
                return CheckResult::down(__('Not a valid web address'));
            }
        }

        $latency = (int) round((hrtime(true) - $started) / 1_000_000);
        $code = $response->status();

        return $code < 400
            ? CheckResult::up(['code' => $code], $latency)
            : CheckResult::down(__('Answered HTTP :code', ['code' => $code]), ['code' => $code], $latency);
    }
}
