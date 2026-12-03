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
        /** The Apple developer team id ("ABCDE12345"): apps on one team share one membership (DL-04). */
        public ?string $appleTeamId = null,
        public ?string $appStoreUrl = null,
        public ?string $currentVersion = null,
        public ?string $lastReleaseOn = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'apple_team_owner' => ['nullable', Rule::in([ManagedBy::Us->value, ManagedBy::Client->value])],
            'apple_team_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{10}$/'],
            'app_store_url' => ['nullable', 'url', 'max:500'],
            'current_version' => ['nullable', 'string', 'max:50'],
            'last_release_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'apple_team_owner', 'label' => 'Apple developer team', 'type' => 'select', 'options' => self::ownerOptions()],
            ['key' => 'apple_team_id', 'label' => 'Apple team id', 'type' => 'text'],
            ['key' => 'app_store_url', 'label' => 'App Store page', 'type' => 'url'],
            ['key' => 'current_version', 'label' => 'Current version', 'type' => 'text'],
            ['key' => 'last_release_on', 'label' => 'Last release', 'type' => 'date'],
        ];
    }

    protected static function normalize(array $validated): array
    {
        if (isset($validated['apple_team_id']) && is_string($validated['apple_team_id'])) {
            $validated['apple_team_id'] = strtoupper($validated['apple_team_id']);
        }

        return $validated;
    }
}
