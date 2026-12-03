<?php

namespace App\Data\ServiceDetails;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Anything that fits no kind yet: a short list of labelled values. */
#[MapName(SnakeCaseMapper::class)]
class OtherDetails extends ServiceDetails
{
    /** @param  list<array{key: string, value: string}>|null  $entries */
    public function __construct(
        public ?array $entries = null,
    ) {}

    public static function inputRules(): array
    {
        return [
            'entries' => ['nullable', 'array', 'max:20'],
            'entries.*' => ['array:key,value'],
            'entries.*.key' => ['required', 'string', 'max:100'],
            'entries.*.value' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function fields(): array
    {
        return [
            ['key' => 'entries', 'label' => 'Details', 'type' => 'pairs', 'hint' => 'Up to 20 labelled values'],
        ];
    }

    protected static function normalize(array $validated): array
    {
        if (isset($validated['entries'])) {
            $validated['entries'] = array_values(array_map(
                fn (array $entry): array => ['key' => trim((string) $entry['key']), 'value' => trim((string) ($entry['value'] ?? ''))],
                $validated['entries'],
            ));
        }

        return $validated;
    }
}
