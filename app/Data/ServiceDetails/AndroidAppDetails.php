<?php

namespace App\Data\ServiceDetails;

use App\Enums\ManagedBy;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The package name is the service's identifier, not a detail. */
#[MapName(SnakeCaseMapper::class)]
class AndroidAppDetails extends ServiceDetails
{
    public function __construct(
        public ?string $playConsoleOwner = null,
        public ?string $storeUrl = null,
        public ?string $currentVersion = null,
        public ?int $targetSdk = null,
        public ?string $lastReleaseOn = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'play_console_owner' => ['nullable', Rule::in([ManagedBy::Us->value, ManagedBy::Client->value])],
            'store_url' => ['nullable', 'url', 'max:500'],
            'current_version' => ['nullable', 'string', 'max:50'],
            'target_sdk' => ['nullable', 'integer', 'min:1', 'max:100'],
            'last_release_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'play_console_owner', 'label' => 'Play Console account', 'type' => 'select', 'options' => self::ownerOptions()],
            ['key' => 'store_url', 'label' => 'Store page', 'type' => 'url'],
            ['key' => 'current_version', 'label' => 'Current version', 'type' => 'text'],
            ['key' => 'target_sdk', 'label' => 'Target SDK', 'type' => 'number', 'hint' => 'Google Play raises the minimum every year'],
            ['key' => 'last_release_on', 'label' => 'Last release', 'type' => 'date'],
        ];
    }
}
