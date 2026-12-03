<?php

namespace App\Data\ServiceDetails;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
class HostingDetails extends ServiceDetails
{
    public const TRACKED = ['plan'];

    public function __construct(
        public ?string $plan = null,
        public ?string $controlPanelUrl = null,
        public ?int $diskGb = null,
        public ?string $location = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'plan' => ['nullable', 'string', 'max:255'],
            'control_panel_url' => ['nullable', 'url', 'max:500'],
            'disk_gb' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'location' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'plan', 'label' => 'Plan', 'type' => 'text'],
            ['key' => 'control_panel_url', 'label' => 'Control panel', 'type' => 'url'],
            ['key' => 'disk_gb', 'label' => 'Disk (GB)', 'type' => 'number'],
            ['key' => 'location', 'label' => 'Location', 'type' => 'text', 'hint' => 'Country or data centre'],
        ];
    }
}
