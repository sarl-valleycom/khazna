<?php

namespace App\Support\Monitors;

use App\Models\Monitor;

interface MonitorRunner
{
    public function run(Monitor $monitor): CheckResult;
}
