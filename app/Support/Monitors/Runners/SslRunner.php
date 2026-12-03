<?php

namespace App\Support\Monitors\Runners;

use App\Models\Monitor;
use App\Support\AlgerianDate;
use App\Support\Monitors\CertificateReader;
use App\Support\Monitors\CheckResult;
use App\Support\Monitors\MonitorRunner;
use RuntimeException;

/** The certificate: warning under 21 days, down when expired or invalid (MON-02). */
class SslRunner implements MonitorRunner
{
    public const WARNING_DAYS = 21;

    public function __construct(private readonly CertificateReader $reader) {}

    public function run(Monitor $monitor): CheckResult
    {
        try {
            $certificate = $this->reader->read($monitor->host());
        } catch (RuntimeException $exception) {
            return CheckResult::down($exception->getMessage());
        }

        $expiresOn = AlgerianDate::toAlgiers($certificate['valid_to'])->startOfDay();
        $days = (int) AlgerianDate::today()->diffInDays($expiresOn, false);
        $value = ['expires_on' => $expiresOn->toDateString(), 'issuer' => $certificate['issuer'], 'days_left' => $days];

        return match (true) {
            $days < 0 => CheckResult::down(__('The certificate expired on :date', ['date' => $expiresOn->format('d M Y')]), $value),
            ! $certificate['verified'] => CheckResult::down(__('The certificate is not valid for this address'), $value),
            $days < self::WARNING_DAYS => CheckResult::warning(trans_choice('{0} The certificate expires today|{1} The certificate expires tomorrow|[2,*] The certificate expires in :count days', $days), $value),
            default => CheckResult::up($value),
        };
    }
}
