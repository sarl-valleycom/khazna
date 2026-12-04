<?php

namespace App\Actions\Clients;

use App\Enums\ClientSource;
use App\Enums\DatePrecision;
use App\Models\Client;
use App\Support\Phone;
use Carbon\CarbonImmutable;

/**
 * Turns validated form input into client columns: trimmed, empty as null, phones and legal
 * identifiers normalized. Legal identifiers are kept only for users allowed to set them;
 * for everyone else they are left out, so they are never changed.
 */
final class ClientAttributes
{
    private const TEXT = [
        'name', 'legal_name', 'contact', 'email', 'address', 'wilaya', 'city', 'website',
        'industry', 'notes',
    ];

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function from(array $validated, bool $withLegal): array
    {
        $attributes = [];

        foreach (self::TEXT as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = self::text($validated[$field]);
            }
        }

        if (isset($attributes['email'])) {
            $attributes['email'] = mb_strtolower($attributes['email']);
        }

        if (array_key_exists('phone', $validated)) {
            $attributes['phone'] = Phone::normalize(self::text($validated['phone']));
        }

        foreach (['kind', 'preferred_language', 'source', 'referred_by_client_id', 'parent_id'] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field] === '' ? null : $validated[$field];
            }
        }

        // Only a referral has a referrer: another source drops the one chosen before, so the
        // page does not say "Came through: Website (<old referrer>)".
        if (array_key_exists('source', $attributes) && $attributes['source'] !== ClientSource::Referral->value) {
            $attributes['referred_by_client_id'] = null;
        }

        if (array_key_exists('client_since', $validated)) {
            [$since, $precision] = self::since($validated['client_since'] ?? null, $validated['client_since_precision'] ?? null);
            $attributes['client_since'] = $since;
            $attributes['client_since_precision'] = $precision;
        }

        if ($withLegal) {
            foreach (Client::LEGAL_FIELDS as $field) {
                if (array_key_exists($field, $validated)) {
                    $value = self::text($validated[$field]);
                    $attributes[$field] = $value === null ? null : strtoupper(preg_replace('/[\s.\-]+/', '', $value) ?? $value);
                }
            }
        }

        return $attributes;
    }

    /**
     * A date known to the month or the year is stored on its first day, so it sorts right.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function since(mixed $date, mixed $precision): array
    {
        if (! is_string($date) || $date === '') {
            return [null, null];
        }

        $precision = DatePrecision::tryFrom((string) $precision) ?? DatePrecision::Day;
        $day = CarbonImmutable::parse($date);

        $day = match ($precision) {
            DatePrecision::Year => $day->startOfYear(),
            DatePrecision::Month => $day->startOfMonth(),
            default => $day,
        };

        return [$day->toDateString(), $precision->value];
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
