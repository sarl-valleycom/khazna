<?php

namespace App\Data\ServiceDetails;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
class WebAppDetails extends ServiceDetails
{
    public function __construct(
        public ?string $url = null,
        public ?string $stagingUrl = null,
        public ?string $stack = null,
        public ?string $repositoryUrl = null,
        public ?int $hostedOnServiceId = null,
        public ?string $environments = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            ...WebsiteDetails::inputRules(),
            'environments' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public static function fields(): array
    {
        return [
            ...WebsiteDetails::fields(),
            ['key' => 'environments', 'label' => 'Environments', 'type' => 'textarea', 'hint' => 'Production, staging, test: where each runs'],
        ];
    }
}
