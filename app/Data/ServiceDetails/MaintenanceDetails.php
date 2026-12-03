<?php

namespace App\Data\ServiceDetails;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
class MaintenanceDetails extends ServiceDetails
{
    public function __construct(
        public ?string $scope = null,
        public ?string $responseCommitment = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'scope' => ['nullable', 'string', 'max:2000'],
            'response_commitment' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'scope', 'label' => 'What is covered', 'type' => 'textarea'],
            ['key' => 'response_commitment', 'label' => 'Response commitment', 'type' => 'text', 'hint' => 'For example: same working day'],
        ];
    }
}
