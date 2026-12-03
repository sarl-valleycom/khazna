<?php

namespace App\Data\ServiceDetails;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The repository is the service's identifier, not a detail. */
#[MapName(SnakeCaseMapper::class)]
class SoftwareDetails extends ServiceDetails
{
    public function __construct(
        public ?string $stack = null,
        public ?string $environments = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'stack' => ['nullable', 'string', 'max:255'],
            'environments' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'stack', 'label' => 'Stack', 'type' => 'text'],
            ['key' => 'environments', 'label' => 'Environments', 'type' => 'textarea', 'hint' => 'Where each installation runs'],
        ];
    }
}
