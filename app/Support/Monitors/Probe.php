<?php

namespace App\Support\Monitors;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Every request a monitor makes: a generic user agent, never a company or client name (MON-04). */
final class Probe
{
    public const USER_AGENT = 'KhaznaMonitor/1.0';

    public const TIMEOUT_SECONDS = 10;

    public static function http(): PendingRequest
    {
        return Http::withUserAgent(self::USER_AGENT)
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::TIMEOUT_SECONDS)
            ->withOptions(['allow_redirects' => ['max' => 3]]);
    }
}
