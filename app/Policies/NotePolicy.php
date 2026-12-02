<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Note;
use App\Models\User;

class NotePolicy
{
    /** Its author for a day (to fix a typo), the owner any time. */
    public function update(User $user, Note $note): bool
    {
        if (! $user->hasCapability(Capability::NotesManage)) {
            return false;
        }

        return $user->isOwner()
            || ($note->author_id === $user->id && $note->created_at !== null && $note->created_at->gt(now()->subDay()));
    }

    public function delete(User $user, Note $note): bool
    {
        return $user->isOwner();
    }
}
