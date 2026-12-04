<?php

namespace App\Support;

/**
 * Algerian phone helpers, for mobiles (05…, 06…, 07…) and landlines (021…, 031…, 041…).
 * Numbers are stored canonically as 213 + the national number (digits only), which is
 * also the form wa.me needs. Only a mobile can be on WhatsApp.
 */
final class Phone
{
    public const ALGERIA_CODE = '213';

    /** Nine digits after the leading 0: 0550 12 34 56. */
    private const MOBILE = '/^[567]\d{8}$/';

    /** Eight digits after the leading 0, the area code first: 021 23 45 67. */
    private const LANDLINE = '/^[234]\d{7}$/';

    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $phone = trim($phone);
        $phone = preg_replace('/^p:/i', '', $phone) ?? $phone;
        $phone = preg_replace('/^(\+|00)?213\s*\(\s*0\s*\)\s*/', '213', $phone) ?? $phone;

        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if (str_starts_with($digits, self::ALGERIA_CODE)) {
            $national = substr($digits, strlen(self::ALGERIA_CODE));

            if (str_starts_with($national, '0')) {
                $national = substr($national, 1);
            }
        } elseif (str_starts_with($digits, '0')) {
            $national = substr($digits, 1);
        } else {
            return null;
        }

        if (preg_match(self::MOBILE, $national) !== 1 && preg_match(self::LANDLINE, $national) !== 1) {
            return null;
        }

        return self::ALGERIA_CODE.$national;
    }

    public static function isMobile(?string $phone): bool
    {
        $normalized = self::normalize($phone);

        return $normalized !== null
            && preg_match(self::MOBILE, substr($normalized, strlen(self::ALGERIA_CODE))) === 1;
    }

    public static function toE164(?string $phone): ?string
    {
        $normalized = self::normalize($phone);

        return $normalized === null ? null : '+'.$normalized;
    }

    public static function toLocal(?string $phone): ?string
    {
        $normalized = self::normalize($phone);

        return $normalized === null ? null : '0'.substr($normalized, strlen(self::ALGERIA_CODE));
    }

    /** A landline is never on WhatsApp, so it gets no link. */
    public static function whatsappUrl(?string $phone): ?string
    {
        return self::isMobile($phone) ? 'https://wa.me/'.self::normalize($phone) : null;
    }

    public static function formatLocal(?string $phone): ?string
    {
        $local = self::toLocal($phone);

        if ($local === null) {
            return null;
        }

        // The area code of a landline is three digits with its 0, a mobile prefix four.
        $prefix = strlen($local) === 9 ? 3 : 4;

        return implode(' ', [substr($local, 0, $prefix), ...str_split(substr($local, $prefix), 2)]);
    }
}
