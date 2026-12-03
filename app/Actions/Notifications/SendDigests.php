<?php

namespace App\Actions\Notifications;

use App\Enums\NotificationType;
use App\Mail\DailyDigest;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\Notifications\NotificationPreferences;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;

/**
 * Sends each person the notifications they received since their last digest (NTF-04), when
 * there are any, grouped by type. Notifications are built for their recipient, so the email
 * carries no amount to someone who may not see amounts (NTF-05).
 */
class SendDigests
{
    /** @return int How many emails were sent. */
    public function handle(): int
    {
        $sent = 0;
        // UTC, as the timestamps it is compared with and stored beside.
        $now = AlgerianDate::now()->utc();

        User::query()->where('active', true)->whereNotNull('email')->orderBy('id')->each(function (User $user) use ($now, &$sent): void {
            $types = NotificationPreferences::digestTypes($user);
            $since = $user->digest_sent_at ?? $now->subDay();

            $notifications = $types === [] ? collect() : $user->notifications()
                ->whereIn('type', $types)
                ->where('created_at', '>', $since)
                ->where('created_at', '<=', $now)
                ->orderBy('created_at')
                ->get();

            if ($notifications->isEmpty()) {
                return;
            }

            $sections = [];

            foreach (NotificationType::cases() as $type) {
                $lines = $notifications
                    ->filter(fn (DatabaseNotification $notification): bool => $notification->type === $type->value)
                    ->map(fn (DatabaseNotification $notification): array => [
                        'title' => (string) ($notification->data['title'] ?? ''),
                        'body' => isset($notification->data['body']) ? (string) $notification->data['body'] : null,
                        'url' => url((string) ($notification->data['url'] ?? '/')),
                    ])
                    ->values()
                    ->all();

                if ($lines !== []) {
                    $sections[] = ['title' => $type->label(), 'lines' => array_values($lines)];
                }
            }

            Mail::to($user)->send(new DailyDigest($user, $sections));
            $user->forceFill(['digest_sent_at' => $now])->save();
            $sent++;
        });

        return $sent;
    }
}
