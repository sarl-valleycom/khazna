<?php

namespace App\Http\Controllers\Settings;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Support\Notifications\NotificationPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Each person's choice per notification type: in the bell, in the daily digest (NTF-03). */
class NotificationPreferenceController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $this->actor($request);
        $preferences = NotificationPreferences::for($user);

        return Inertia::render('settings/Notifications', [
            'types' => collect(NotificationType::cases())
                ->filter(fn (NotificationType $type): bool => $user->hasCapability($type->capability()))
                ->map(fn (NotificationType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'description' => $type->description(),
                    'inApp' => $preferences[$type->value]['in_app'],
                    'digest' => $preferences[$type->value]['digest'],
                ])->values()->all(),
            'hasEmail' => filled($user->email),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->actor($request);

        $validated = $request->validate([
            'preferences' => ['required', 'array:'.implode(',', NotificationType::values())],
            'preferences.*' => ['array:in_app,digest'],
            'preferences.*.in_app' => ['required', 'boolean'],
            'preferences.*.digest' => ['required', 'boolean'],
        ]);

        $stored = [];

        foreach ($validated['preferences'] as $type => $row) {
            $kind = NotificationType::from($type);

            // A type this person may not receive stays off whatever is sent.
            if (! $user->hasCapability($kind->capability())) {
                continue;
            }

            $stored[$type] = ['in_app' => (bool) $row['in_app'], 'digest' => (bool) $row['digest']];
        }

        $user->forceFill(['notification_preferences' => $stored])->save();

        return to_route('notification-preferences.edit')->with('success', __('Notification preferences saved.'));
    }
}
