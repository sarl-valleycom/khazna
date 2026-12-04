<?php

namespace App\Support\Monitors;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Every request a monitor makes: a generic user agent, never a company or client name (MON-04). */
final class Probe
{
    public const USER_AGENT = 'KhaznaMonitor/1.0';

    public const TIMEOUT_SECONDS = 10;

    public const MAX_REDIRECTS = 3;

    public static function http(): PendingRequest
    {
        return Http::withUserAgent(self::USER_AGENT)
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::TIMEOUT_SECONDS)
            ->withOptions(['allow_redirects' => ['max' => self::MAX_REDIRECTS]]);
    }

    /**
     * A request to a monitor's own target: it connects only to the addresses already checked
     * (so the name cannot point elsewhere a moment later), and follows no redirect by itself,
     * so each hop is checked first.
     *
     * @param  list<string>  $addresses  From PublicHost.
     */
    public static function pinned(string $host, int $port, array $addresses): PendingRequest
    {
        $request = self::http()->withoutRedirecting();

        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false || $addresses === []) {
            return $request;
        }

        $list = implode(',', array_map(fn (string $address): string => str_contains($address, ':') ? '['.$address.']' : $address, $addresses));

        return $request->withOptions(['curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.$list]]]);
    }

    /**
     * What went wrong, in words a person reads on the Today page. cURL's own message (error
     * number, milliseconds, a link to its documentation) says nothing more that anyone acts on.
     */
    public static function reason(string $message): string
    {
        if (preg_match('/cURL error (\d+)/', $message, $match) !== 1) {
            return __('Could not connect');
        }

        return match ((int) $match[1]) {
            6 => __('Name not found'),
            28 => __('No answer within :seconds seconds', ['seconds' => self::TIMEOUT_SECONDS]),
            35, 51, 58, 59, 60, 64, 83, 90, 91 => __('Certificate problem'),
            47 => __('Too many redirects'),
            52 => __('Connection closed without an answer'),
            55, 56 => __('Connection cut'),
            1, 3 => __('Not a valid web address'),
            default => __('Could not connect'),
        };
    }

    /** A detail stored before the messages above were readable, shown readable. */
    public static function readable(?string $detail): ?string
    {
        if ($detail === null || ! str_contains($detail, 'cURL error')) {
            return $detail;
        }

        return self::reason($detail);
    }
}
