<?php

namespace App\Actions\Notes;

use App\Models\Note;
use Illuminate\Support\Facades\DB;

/** Edits stay in the audit log and the note shows "edited"; its timeline entry keeps what was first written. */
class UpdateNote
{
    public function handle(Note $note, string $body, bool $pinned): Note
    {
        return DB::transaction(function () use ($note, $body, $pinned): Note {
            $note = Note::query()->lockForUpdate()->findOrFail($note->id);
            $body = trim($body);

            $note->update([
                'body' => $body,
                'pinned' => $pinned || $note->kind->value === 'warning',
                'edited_at' => $note->body !== $body ? now() : $note->edited_at,
            ]);

            return $note;
        });
    }
}
