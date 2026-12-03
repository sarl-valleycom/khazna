<?php

namespace App\Support\Notifications;

use App\Enums\NotificationType;
use App\Models\User;

/**
 * Each person's choice per notification type (NTF-03): in the bell, in the daily digest.
 * Everything is on until they turn it off; a type they may not receive is never on.
 */
final class NotificationPreferences
{
    /** @return array<string, array{in_app: bool, digest: bool}> */
    public static function for(User $user): array
    {
        // A user built in memory (never read back) has no such attribute yet: nothing chosen.
        $stored = array_key_exists('notification_preferences', $user->getAttributes()) && is_array($user->notification_preferences)
            ? $user->notification_preferences
            : [];
        $preferences = [];

        foreach (NotificationType::cases() as $type) {
            $allowed = $user->hasCapability($type->capability());
            $row = is_array($stored[$type->value] ?? null) ? $stored[$type->value] : [];

            $preferences[$type->value] = [
                'in_app' => $allowed && ($row['in_app'] ?? true) !== false,
                'digest' => $allowed && ($row['digest'] ?? true) !== false,
            ];
        }

        return $preferences;
    }

    public static function wants(User $user, NotificationType $type): bool
    {
        $row = self::for($user)[$type->value];

        return $row['in_app'] || $row['digest'];
    }

    /** @return list<string> The types shown in this person's bell. */
    public static function inAppTypes(User $user): array
    {
        return array_keys(array_filter(self::for($user), fn (array $row): bool => $row['in_app']));
    }

    /** @return list<string> The types in this person's digest. */
    public static function digestTypes(User $user): array
    {
        return array_keys(array_filter(self::for($user), fn (array $row): bool => $row['digest']));
    }
}
