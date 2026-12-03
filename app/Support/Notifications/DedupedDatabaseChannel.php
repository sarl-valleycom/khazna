<?php

namespace App\Support\Notifications;

use App\Notifications\KhaznaNotification;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/** The database channel, with the key that keeps one thing from being notified twice. */
class DedupedDatabaseChannel extends DatabaseChannel
{
    /**
     * @param  mixed  $notifiable
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification)
    {
        return [
            ...parent::buildPayload($notifiable, $notification),
            'dedupe_key' => $notification instanceof KhaznaNotification ? $notification->dedupeKey : null,
        ];
    }
}
