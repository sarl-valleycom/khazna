<?php

namespace App\Http\Controllers\Vault;

use App\Enums\Capability;
use App\Http\Controllers\Controller;
use App\Models\Credential;
use App\Models\User;
use App\Support\Vault\OffboardingReport;
use Inertia\Inertia;
use Inertia\Response;

/** The rotation checklist for someone who lost vault access (VLT-14). */
class OffboardingController extends Controller
{
    public function __invoke(User $user): Response
    {
        $this->authorize('audit', Credential::class);

        return Inertia::render('vault/Offboarding', [
            'person' => [
                'id' => $user->id,
                'name' => $user->name,
                'active' => $user->active,
                'hasAccess' => $user->active && $user->hasCapability(Capability::VaultUse),
            ],
            'rows' => OffboardingReport::for($user),
        ]);
    }
}
