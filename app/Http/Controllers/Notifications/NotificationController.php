<?php

namespace App\Http\Controllers\Notifications;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Support\AlgerianDate;
use App\Support\Notifications\NotificationPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The bell (NTF-01): the latest notifications of the types this person keeps in the bell,
 * and marking one or all of them read. Data only; the bell is drawn by the layout.
 */
class NotificationController extends Controller
{
    private const LIMIT = 30;

    public function index(Request $request): JsonResponse
    {
        $user = $this->actor($request);
        $types = NotificationPreferences::inAppTypes($user);

        $notifications = $user->notifications()
            ->whereIn('type', $types)
            ->latest()
            ->limit(self::LIMIT)
            ->get();

        return response()->json([
            'unread' => $user->unreadNotifications()->whereIn('type', $types)->count(),
            'items' => $notifications->map(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id,
                'type' => $notification->type,
                'typeLabel' => NotificationType::tryFrom($notification->type)?->label() ?? '',
                'title' => (string) ($notification->data['title'] ?? ''),
                'body' => $notification->data['body'] ?? null,
                'url' => $notification->data['url'] ?? null,
                'action' => $notification->data['action'] ?? null,
                'createdAt' => $notification->created_at !== null ? AlgerianDate::toAlgiers($notification->created_at)->toIso8601String() : null,
                'read' => $notification->read_at !== null,
            ])->values()->all(),
        ]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $this->actor($request)->unreadNotifications()->whereKey($notification)->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->actor($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
