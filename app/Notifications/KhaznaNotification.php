<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Support\Notifications\DedupedDatabaseChannel;
use Illuminate\Notifications\Notification;

/**
 * One line in the bell and the digest: a title, an optional detail, and where to go.
 * Built for one recipient, so it only says what that person may see (NTF-05).
 */
class KhaznaNotification extends Notification
{
    public function __construct(
        public readonly NotificationType $kind,
        public readonly string $title,
        public readonly ?string $body,
        public readonly string $url,
        public readonly string $dedupeKey,
        public readonly ?string $action = null,
    ) {}

    /** @return list<class-string> */
    public function via(object $notifiable): array
    {
        return [DedupedDatabaseChannel::class];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->kind->value;
    }

    /** @return array{title: string, body: string|null, url: string, action: string|null} */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'action' => $this->action,
        ];
    }
}
