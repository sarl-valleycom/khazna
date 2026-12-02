<?php

namespace App\Actions\Notes;

use App\Actions\Timeline\RedactEvent;
use App\Models\ClientEvent;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A note removed by mistake or for privacy: soft-deleted, and its timeline entry redacted. */
class DeleteNote
{
    public function __construct(private readonly RedactEvent $redact) {}

    public function handle(User $actor, Note $note): void
    {
        DB::transaction(function () use ($actor, $note): void {
            $note->delete();

            ClientEvent::query()
                ->where('subject_type', $note->getMorphClass())
                ->where('subject_id', $note->id)
                ->whereNull('redacted_at')
                ->get()
                ->each(fn (ClientEvent $event) => $this->redact->handle($actor, $event, __('The note was removed.')));
        });
    }
}
