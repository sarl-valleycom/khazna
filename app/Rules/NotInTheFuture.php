<?php

namespace App\Rules;

use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An Algiers wall-clock value from a datetime-local input (Y-m-d\TH:i) that
 * must not lie after "now". A value that does not match the format is left
 * to the date_format rule.
 */
final class NotInTheFuture implements ValidationRule
{
    public function __construct(private readonly string $message) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $moment = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $value, AlgerianDate::TZ);

        if ($moment instanceof CarbonImmutable && $moment->gt(AlgerianDate::now())) {
            $fail($this->message);
        }
    }
}
