<?php

namespace App\Support\Deadlines;

use App\Enums\DeadlineKind;
use App\Enums\DeadlineRecurs;
use App\Enums\DeadlineStatus;
use App\Enums\EmailProvider;
use App\Enums\ManagedBy;
use App\Enums\ServiceKind;
use App\Models\Service;
use App\Models\ServiceDeadline;
use App\Models\Setting;
use App\Support\AlgerianDate;
use Carbon\CarbonImmutable;

/**
 * The deadlines each kind of service has at its providers (architecture 5, DL-01): a domain's
 * registry expiry, a hosting plan's, a provider-billed email subscription, Google Play's
 * yearly target API date, and the Apple Developer membership when the team is ours.
 */
final class DefaultDeadlines
{
    /**
     * An automatic deadline has its date without asking (a setting).
     *
     * @return list<array{kind: DeadlineKind, label: string, recurs: DeadlineRecurs, automatic: bool}>
     */
    public static function for(Service $service): array
    {
        $details = is_array($service->details) ? $service->details : [];

        return match ($service->kind) {
            ServiceKind::Domain => [self::entry(DeadlineKind::RegistryExpiry)],
            ServiceKind::Hosting => [self::entry(DeadlineKind::HostingExpiry)],
            ServiceKind::Email => in_array($details['provider'] ?? null, [EmailProvider::GoogleWorkspace->value, EmailProvider::Microsoft365->value, EmailProvider::Zoho->value], true)
                ? [self::entry(DeadlineKind::License)]
                : [],
            ServiceKind::AndroidApp => [self::entry(DeadlineKind::StoreTargetApi, automatic: true)],
            ServiceKind::IosApp => ($details['apple_team_owner'] ?? null) === ManagedBy::Us->value
                ? [self::entry(DeadlineKind::StoreMembership)]
                : [],
            default => [],
        };
    }

    /**
     * The dates a form should ask for a kind, before the service exists: every possible one,
     * conditional ones included (they are optional).
     *
     * @return list<array{kind: string, label: string}>
     */
    public static function promptsForKind(ServiceKind $kind): array
    {
        $kinds = match ($kind) {
            ServiceKind::Domain => [DeadlineKind::RegistryExpiry],
            ServiceKind::Hosting => [DeadlineKind::HostingExpiry],
            ServiceKind::Email => [DeadlineKind::License],
            ServiceKind::IosApp => [DeadlineKind::StoreMembership],
            default => [],
        };

        return array_map(fn (DeadlineKind $deadline): array => ['kind' => $deadline->value, 'label' => $deadline->dateLabel()], $kinds);
    }

    /** Google Play's next target API deadline: the date in settings, this year or next (DL-03). */
    public static function targetApiDate(?CarbonImmutable $today = null): CarbonImmutable
    {
        $today ??= AlgerianDate::today();
        [$month, $day] = self::targetApiMonthDay();

        $date = self::onYear($today->year, $month, $day);

        return $date->toDateString() >= $today->toDateString() ? $date : self::onYear($today->year + 1, $month, $day);
    }

    /** The Google Play target API date in a given year. */
    public static function targetApiDateIn(int $year): CarbonImmutable
    {
        [$month, $day] = self::targetApiMonthDay();

        return self::onYear($year, $month, $day);
    }

    /**
     * The kinds a service's deadlines already answer for: one still to handle, or one dismissed
     * since the service last went live ("the client renews it himself"). They are not asked for
     * again; a service that ended and came back is asked afresh.
     *
     * @param  iterable<ServiceDeadline>  $deadlines  All of the service's deadlines.
     * @return list<DeadlineKind>
     */
    public static function coveredKinds(Service $service, iterable $deadlines): array
    {
        $since = $service->activated_on?->toDateString();
        $kinds = [];

        foreach ($deadlines as $deadline) {
            $dismissedSince = $deadline->status === DeadlineStatus::Dismissed
                && ($since === null || (string) $deadline->handled_on?->toDateString() >= $since);

            if ($deadline->status->isPending() || $dismissedSince) {
                $kinds[$deadline->kind->value] = $deadline->kind;
            }
        }

        return array_values($kinds);
    }

    /** @return array{0: int, 1: int} The month and day of the setting ('MM-DD'), 31 August when unset or invalid. */
    public static function targetApiMonthDay(): array
    {
        $setting = (string) Setting::current(Setting::STORE_TARGET_API_DATE, '08-31');

        if (preg_match('/^(\d{2})-(\d{2})$/', $setting, $match) !== 1 || ! checkdate((int) $match[1], (int) $match[2], 2000)) {
            return [8, 31];
        }

        return [(int) $match[1], (int) $match[2]];
    }

    /** 29 February falls back to the 28th in other years. */
    private static function onYear(int $year, int $month, int $day): CarbonImmutable
    {
        $first = CarbonImmutable::parse(sprintf('%04d-%02d-01', $year, $month), 'Africa/Algiers');

        return $first->setDay(min($day, $first->daysInMonth));
    }

    /** @return array{kind: DeadlineKind, label: string, recurs: DeadlineRecurs, automatic: bool} */
    private static function entry(DeadlineKind $kind, bool $automatic = false): array
    {
        return ['kind' => $kind, 'label' => $kind->label(), 'recurs' => DeadlineRecurs::Yearly, 'automatic' => $automatic];
    }
}
