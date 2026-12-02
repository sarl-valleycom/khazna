<?php

namespace App\Actions\Timeline;

use App\Models\ClientEvent;

/** Pinned events stay at the top of a client's timeline. */
class PinEvent
{
    public function handle(ClientEvent $event, bool $pinned): ClientEvent
    {
        $event->update(['pinned' => $pinned]);

        return $event;
    }
}
