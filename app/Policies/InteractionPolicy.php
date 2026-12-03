<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Interaction;
use App\Models\User;

class InteractionPolicy
{
    /** Follow-ups are team work: whoever may log interactions may close one. */
    public function completeFollowUp(User $user, Interaction $interaction): bool
    {
        return $user->hasCapability(Capability::NotesManage);
    }
}
