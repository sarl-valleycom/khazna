<?php

namespace App\Http\Middleware;

use App\Data\AuthData;
use App\Data\FlashData;
use App\Data\OfficeOptionData;
use App\Data\SettingsData;
use App\Data\UserData;
use App\Enums\Capability;
use App\Models\Due;
use App\Models\Office;
use App\Models\User;
use App\Support\Notifications\NotificationPreferences;
use App\Support\Today\SidebarCounts;
use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * After a change made by this person (a reminder sent, a deadline handled), their sidebar
     * counts are counted again on the next page instead of being kept for minutes.
     */
    public function handle(Request $request, Closure $next)
    {
        $response = parent::handle($request, $next);
        $user = $request->user();

        if (! $request->isMethodSafe() && $user instanceof User) {
            SidebarCounts::forget($user);
        }

        return $response;
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $abilities = [
            'view-salaries' => $user?->can('view-salaries') ?? false,
            'view-attendance' => $user?->can('view-attendance') ?? false,
            'manage-attendance' => $user?->can('manage-attendance') ?? false,
            // Recording payments made before Khazna: owner and finance.
            'record-history' => $user?->can('recordHistory', Due::class) ?? false,
            // Every capability, so the interface asks the same question as the server.
            ...collect(Capability::cases())->mapWithKeys(fn (Capability $capability): array => [
                $capability->value => $user?->hasCapability($capability) ?? false,
            ])->all(),
        ];

        $userData = UserData::fromUser($user, $abilities);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'company' => config('khazna.company'),
            'auth' => new AuthData(
                user: $userData,
                role: $userData?->role,
            ),
            'flash' => FlashData::fromSession($request->session()),
            // Closures: only evaluated when a response includes them, so partial reloads skip the queries.
            'settings' => fn (): SettingsData => SettingsData::fromCurrentSettings(),
            'offices' => fn (): array => $user === null
                ? []
                : Office::query()
                    ->visibleTo($user)
                    ->where('active', true)
                    ->orderBy('name')
                    ->get()
                    ->map(fn (Office $office): OfficeOptionData => new OfficeOptionData(
                        id: $office->id,
                        name: $office->name,
                        city: $office->city,
                    ))
                    ->all(),
            // The numbers next to Renewals, Deadlines and Monitors (TOD-03), and the bell (NTF-01).
            'counts' => fn (): ?array => $user === null ? null : [
                ...SidebarCounts::for($user),
                'notifications' => $user->unreadNotifications()->whereIn('type', NotificationPreferences::inAppTypes($user))->count(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
