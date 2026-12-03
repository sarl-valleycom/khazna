<?php

namespace App\Data\ServiceDetails;

use App\Enums\ManagedBy;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The bundle id is the service's identifier, not a detail. */
#[MapName(SnakeCaseMapper::class)]
class IosAppDetails extends ServiceDetails
{
    public function __construct(
        public ?string $appleTeamOwner = null,
        public ?string $appStoreUrl = null,
        public ?string $currentVersion = null,
        public ?string $lastReleaseOn = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'apple_team_owner' => ['nullable', Rule::in([ManagedBy::Us->value, ManagedBy::Client->value])],
            'app_store_url' => ['nullable', 'url', 'max:500'],
            'current_version' => ['nullable', 'string', 'max:50'],
            'last_release_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'apple_team_owner', 'label' => 'Apple developer team', 'type' => 'select', 'options' => self::ownerOptions()],
            ['key' => 'app_store_url', 'label' => 'App Store page', 'type' => 'url'],
            ['key' => 'current_version', 'label' => 'Current version', 'type' => 'text'],
            ['key' => 'last_release_on', 'label' => 'Last release', 'type' => 'date'],
        ];
    }
}
