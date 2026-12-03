<?php

namespace App\Data\ServiceDetails;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
class WebsiteDetails extends ServiceDetails
{
    public function __construct(
        public ?string $url = null,
        public ?string $stagingUrl = null,
        public ?string $stack = null,
        public ?string $repositoryUrl = null,
        public ?int $hostedOnServiceId = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'url' => ['nullable', 'url', 'max:500'],
            'staging_url' => ['nullable', 'url', 'max:500'],
            'stack' => ['nullable', 'string', 'max:255'],
            'repository_url' => ['nullable', 'url', 'max:500'],
            'hosted_on_service_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'url', 'label' => 'Address', 'type' => 'url'],
            ['key' => 'staging_url', 'label' => 'Staging address', 'type' => 'url'],
            ['key' => 'stack', 'label' => 'Stack or CMS', 'type' => 'text', 'hint' => 'WordPress, Laravel, Next.js…'],
            ['key' => 'repository_url', 'label' => 'Repository', 'type' => 'url'],
            ['key' => 'hosted_on_service_id', 'label' => 'Hosted on', 'type' => 'service', 'hint' => 'A hosting service of this client'],
        ];
    }
}
