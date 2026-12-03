<?php

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class SettingsPageData extends Data
{
    /**
     * @param  array<string, string>  $weekStartOptions
     * @param  array<string, string>  $renewalLadder  Cycle => offsets as typed, e.g. "-60, -30, 0, 7".
     * @param  array<string, string>  $renewalCycles  Cycle => label.
     * @param  array<string, array<string, string>>  $renewalTemplates  Phase (before, today, after) => language (fr, ar) => text.
     */
    public function __construct(
        public string $weekStart,
        public string $reminderTemplate,
        public string $currencyLabel,
        public int $salaryDueDay,
        public int $milestonePaymentTermDays,
        public array $weekStartOptions,
        public array $renewalLadder,
        public array $renewalCycles,
        public array $renewalTemplates,
        public int $storeTargetApiMonth,
        public int $storeTargetApiDay,
        public int $suspensionAfterDays,
        public int $monitorQuietDays,
    ) {}
}
