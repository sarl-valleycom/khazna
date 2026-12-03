<?php

namespace App\Policies;

use App\Enums\Capability;
use App\Models\Service;
use App\Models\User;

/** Services are company-wide like clients. Amounts on them follow billing access, not this policy. */
class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasCapability(Capability::ServicesView);
    }

    public function view(User $user, Service $service): bool
    {
        return $user->hasCapability(Capability::ServicesView) && $service->client()->exists();
    }

    public function create(User $user): bool
    {
        return $user->hasCapability(Capability::ServicesCreate);
    }

    /** Edit details, move through statuses, replace and assign. */
    public function update(User $user, Service $service): bool
    {
        return $user->hasCapability(Capability::ServicesManage) && $service->client()->exists();
    }

    /** Give services brought over from old contracts their real type (06.4). */
    public function classify(User $user): bool
    {
        return $user->hasCapability(Capability::CatalogManage);
    }

    /** What a service costs us, from supplier lines that point to it. */
    public function viewCost(User $user): bool
    {
        return $user->hasCapability(Capability::InsightsMargin);
    }
}
