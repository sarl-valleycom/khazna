<?php

namespace App\Support\Today;

use App\Enums\Capability;
use App\Models\User;
use App\Queries\DeadlineQuery;
use App\Queries\RenewalQuery;
use App\Support\AlgerianDate;
use Illuminate\Support\Facades\Cache;

/**
 * The numbers next to Renewals, Deadlines and Monitors in the sidebar (TOD-03): renewals to
 * contact today, deadlines overdue or within 7 days, monitors not up. Kept for a few minutes
 * per person, so a page view does not recount them.
 */
final class SidebarCounts
{
    /** @return array{renewals: int|null, deadlines: int|null, monitors: int|null} */
    public static function for(User $user): array
    {
        return Cache::remember('sidebar-counts:'.$user->id, now()->addMinutes(5), function () use ($user): array {
            $today = AlgerianDate::today();
            $services = $user->hasCapability(Capability::ServicesView);

            return [
                'renewals' => $user->hasCapability(Capability::BillingView) ? app(RenewalQuery::class)->toContactToday($user, $today)->count() : null,
                'deadlines' => $services ? app(DeadlineQuery::class)->urgent($today)->count() : null,
                'monitors' => $services ? MonitorRows::failing()->count() : null,
            ];
        });
    }

    public static function forget(User $user): void
    {
        Cache::forget('sidebar-counts:'.$user->id);
    }
}
