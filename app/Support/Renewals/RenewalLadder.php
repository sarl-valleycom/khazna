<?php

namespace App\Support\Renewals;

use App\Enums\Cycle;
use App\Enums\Language;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * When to contact a client about a renewal (REN-03), and what to say (REN-05). Each cycle has
 * steps in days around the renewal date (negative before it). A renewal is to contact today
 * once a step is reached and nobody has contacted the client since that step.
 *
 * Messages exist per phase of the ladder (before the date, on the day, after it) and per
 * language (French, Arabic); other languages read the French one.
 */
final class RenewalLadder
{
    public const DEFAULT_STEPS = [
        'yearly' => [-60, -30, -7, 0, 7, 15],
        'quarterly' => [-21, -7, 0, 7],
        'monthly' => [-7, 0, 5],
    ];

    public const PHASES = ['before', 'today', 'after'];

    public const LANGUAGES = ['fr', 'ar'];

    public const DEFAULT_TEMPLATES = [
        'before' => [
            'fr' => 'Bonjour {client}, vos services {services} arrivent à échéance le {renewal_date}. Le renouvellement est de {amount}. Merci de nous confirmer si vous souhaitez continuer.',
            'ar' => 'مرحبا {client}، تنتهي خدماتكم {services} بتاريخ {renewal_date}. مبلغ التجديد {amount}. يرجى تأكيد رغبتكم في الاستمرار.',
        ],
        'today' => [
            'fr' => "Bonjour {client}, le renouvellement de {services} ({amount}) est dû aujourd'hui, le {renewal_date}. Merci de procéder au règlement pour éviter toute interruption.",
            'ar' => 'مرحبا {client}، تجديد {services} ({amount}) مستحق اليوم {renewal_date}. يرجى التسديد لتفادي أي انقطاع.',
        ],
        'after' => [
            'fr' => "Bonjour {client}, le renouvellement de {services} ({amount}) était dû le {renewal_date}. Vos services sont payés jusqu'au {paid_through}. Merci de régulariser au plus vite.",
            'ar' => 'مرحبا {client}، كان تجديد {services} ({amount}) مستحقا بتاريخ {renewal_date}. خدماتكم مدفوعة إلى غاية {paid_through}. يرجى التسوية في أقرب وقت.',
        ],
    ];

    /** @return array<string, list<int>> Cycle value => offsets, sorted. */
    public static function all(): array
    {
        $stored = json_decode((string) Setting::current(Setting::RENEWAL_LADDER, ''), true);
        $steps = self::DEFAULT_STEPS;

        foreach (array_keys($steps) as $cycle) {
            $values = is_array($stored) && is_array($stored[$cycle] ?? null) ? $stored[$cycle] : null;

            if ($values !== null) {
                $steps[$cycle] = self::clean($values);
            }
        }

        return $steps;
    }

    /** @return list<int> */
    public static function steps(Cycle $cycle): array
    {
        return self::all()[$cycle->value] ?? [];
    }

    /**
     * Offsets as given by a person: whole days between a year before and a year after, unique, sorted.
     *
     * @param  array<int|string, mixed>  $values
     * @return list<int>
     */
    public static function clean(array $values): array
    {
        $steps = array_values(array_unique(array_map(intval(...), array_filter($values, fn ($value): bool => is_numeric($value) && abs((int) $value) <= 366))));
        sort($steps);

        return $steps;
    }

    /** The latest step reached by today, or null before the first one. */
    public static function currentStep(Cycle $cycle, CarbonImmutable $renewalOn, CarbonImmutable $today): ?int
    {
        $reached = null;

        foreach (self::steps($cycle) as $offset) {
            if ($renewalOn->addDays($offset)->toDateString() <= $today->toDateString()) {
                $reached = $offset;
            }
        }

        return $reached;
    }

    /**
     * To contact today: a step is reached and nobody has contacted the client since it was.
     * A confirmed renewal needs no more asking before its date, only chasing after it.
     */
    public static function toContact(Cycle $cycle, CarbonImmutable $renewalOn, ?CarbonImmutable $lastContact, CarbonImmutable $today, bool $confirmed = false): bool
    {
        $step = self::currentStep($cycle, $renewalOn, $today);

        if ($step === null || ($confirmed && $step < 0)) {
            return false;
        }

        return $lastContact === null || $lastContact->toDateString() < $renewalOn->addDays($step)->toDateString();
    }

    public static function stepLabel(int $offset): string
    {
        return match (true) {
            $offset === 0 => 'On the day',
            $offset < 0 => abs($offset).' days before',
            default => $offset.' days after',
        };
    }

    /**
     * The step as a notice on the ladder, e.g. "Notice 5 days after the date". Shown next to
     * how late the renewal is, so the step is never read as the lateness.
     */
    public static function noticeLabel(int $offset): string
    {
        return match (true) {
            $offset === 0 => 'Notice on the day',
            $offset < 0 => 'Notice '.self::days(abs($offset)).' before the date',
            default => 'Notice '.self::days($offset).' after the date',
        };
    }

    private static function days(int $count): string
    {
        return $count === 1 ? '1 day' : $count.' days';
    }

    public static function phase(CarbonImmutable $renewalOn, CarbonImmutable $today): string
    {
        return match ($renewalOn->toDateString() <=> $today->toDateString()) {
            1 => 'before',
            0 => 'today',
            default => 'after',
        };
    }

    /** @return array<string, array<string, string>> Phase => language => text. */
    public static function templates(): array
    {
        $stored = json_decode((string) Setting::current(Setting::RENEWAL_TEMPLATES, ''), true);
        $templates = self::DEFAULT_TEMPLATES;

        foreach (self::PHASES as $phase) {
            foreach (self::LANGUAGES as $language) {
                $text = is_array($stored) ? ($stored[$phase][$language] ?? null) : null;

                if (is_string($text) && trim($text) !== '') {
                    $templates[$phase][$language] = $text;
                }
            }
        }

        return $templates;
    }

    /** The template for a phase in the client's language, French when there is none in it. */
    public static function template(string $phase, ?Language $language): string
    {
        $templates = self::templates()[$phase] ?? self::DEFAULT_TEMPLATES['before'];
        $code = $language?->value;

        return $templates[in_array($code, self::LANGUAGES, true) ? $code : 'fr'];
    }
}
