<?php

namespace App\Data\ServiceDetails;

use App\Enums\ManagedBy;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\Data;

/**
 * The typed details of one service kind, stored in services.details. Each kind declares its
 * fields once: the rules validate input, and fields() describes the form, so the form and
 * the stored shape cannot drift apart. Unknown keys are refused, never silently stored.
 */
abstract class ServiceDetails extends Data
{
    // No static method here may start with "from": laravel-data treats those as creation
    // methods of its own, and from() would call back into them.

    /** Details fields whose change is a story worth telling on the timeline (service.changed). */
    public const TRACKED = [];

    /**
     * Validation rules, keyed by stored (snake_case) name. A key with a dot validates the
     * items of a list.
     *
     * @return array<string, list<mixed>>
     */
    abstract public static function inputRules(): array;

    /**
     * What the form shows, in order. Types: text, url, number, date, boolean, select,
     * textarea, list (one value per line), service (another service of the client), pairs.
     *
     * @return list<array{key: string, label: string, type: string, options?: list<array{value: string, label: string}>, hint?: string}>
     */
    abstract public static function fields(): array;

    /**
     * Validated details from a form or an import. Throws a validation error keyed under
     * `$prefix` (details.mailbox_count) so the form shows it next to the field.
     *
     * @param  array<string, mixed>  $input
     */
    public static function parseInput(array $input, string $prefix = 'details'): static
    {
        $allowed = array_values(array_filter(array_keys(static::inputRules()), fn (string $key): bool => ! str_contains($key, '.')));
        $unknown = array_diff(array_keys($input), $allowed);

        if ($unknown !== []) {
            throw ValidationException::withMessages(array_combine(
                array_map(fn (int|string $key): string => $prefix.'.'.$key, array_values($unknown)),
                array_fill(0, count($unknown), __('This field does not belong to this kind of service.')),
            ));
        }

        // Empty strings from the form mean "not set".
        $input = array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value), $input);

        $validator = Validator::make($input, static::inputRules());

        if ($validator->fails()) {
            $messages = [];

            foreach ($validator->errors()->messages() as $key => $errors) {
                $messages[$prefix.'.'.$key] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }

        /** @var array<string, mixed> $validated */
        $validated = $validator->validated();

        return static::from(static::normalize($validated));
    }

    /**
     * Stored details, read leniently: rows written before a field existed still load.
     *
     * @param  array<string, mixed>|null  $stored
     */
    public static function loadStored(?array $stored): static
    {
        $allowed = array_flip(array_filter(array_keys(static::inputRules()), fn (string $key): bool => ! str_contains($key, '.')));

        return static::from(array_intersect_key($stored ?? [], $allowed));
    }

    /**
     * What is stored: set values only, by stored name.
     *
     * @return array<string, mixed>
     */
    public function toStored(): array
    {
        return array_filter($this->toArray(), fn (mixed $value): bool => $value !== null && $value !== [] && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected static function normalize(array $validated): array
    {
        return $validated;
    }

    /** @return list<array{value: string, label: string}> */
    protected static function ownerOptions(bool $thirdParty = false): array
    {
        $owners = $thirdParty ? ManagedBy::cases() : [ManagedBy::Us, ManagedBy::Client];

        return array_map(fn (ManagedBy $owner): array => ['value' => $owner->value, 'label' => $owner->label()], $owners);
    }
}
