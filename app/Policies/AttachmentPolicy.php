<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Attachment;
use App\Models\User;

class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        return $user->hasCapability(Capability::ClientsView);
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        return $user->hasCapability(Capability::ClientsManage);
    }
}
