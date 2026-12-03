<?php

namespace App\Support\Monitors\Runners;

use App\Enums\MonitorKind;
use App\Models\Monitor;
use App\Support\Monitors\CheckResult;
use App\Support\Monitors\DnsResolver;
use App\Support\Monitors\MonitorRunner;

/**
 * MX or A records against the expected ones (MON-02). No records at all is down; different
 * records are a warning: the client may have moved their email or site elsewhere. With no
 * expected values yet, the first answer becomes the expected one.
 */
class DnsRunner implements MonitorRunner
{
    public function __construct(private readonly DnsResolver $dns) {}

    public function run(Monitor $monitor): CheckResult
    {
        $host = $monitor->host();
        $found = $monitor->kind === MonitorKind::DnsMx ? $this->dns->mx($host) : $this->dns->a($host);
        $found = self::normalize($found);

        if ($found === []) {
            return CheckResult::down($monitor->kind === MonitorKind::DnsMx ? __('No MX records') : __('No A records'), ['found' => []]);
        }

        $expected = self::normalize(is_array($monitor->expected) ? array_values(array_filter($monitor->expected, 'is_string')) : []);

        if ($expected === [] || $expected === $found) {
            return CheckResult::up(['found' => $found]);
        }

        return CheckResult::warning(__('Now points to :found', ['found' => implode(', ', $found)]), ['found' => $found, 'expected' => $expected]);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    public static function normalize(array $values): array
    {
        $values = array_values(array_unique(array_filter(array_map(fn (string $value): string => rtrim(mb_strtolower(trim($value)), '.'), $values))));
        sort($values);

        return $values;
    }
}
