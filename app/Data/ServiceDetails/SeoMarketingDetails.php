<?php

namespace App\Data\ServiceDetails;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
class SeoMarketingDetails extends ServiceDetails
{
    public function __construct(
        public ?string $platforms = null,
        public ?int $reportingDay = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'platforms' => ['nullable', 'string', 'max:500'],
            'reporting_day' => ['nullable', 'integer', 'min:1', 'max:31'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'platforms', 'label' => 'Platforms', 'type' => 'text', 'hint' => 'Google, Facebook, Instagram…'],
            ['key' => 'reporting_day', 'label' => 'Report sent on day', 'type' => 'number', 'hint' => 'Day of the month'],
        ];
    }
}
