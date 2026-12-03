<?php

namespace App\Actions\Credentials;

use App\Enums\CredentialAction;
use App\Models\Credential;
use App\Models\User;
use App\Support\Vault\AccessLog;
use Illuminate\Support\Facades\DB;

/**
 * Edits what a credential is (label, URL, username, owner, sensitivity, rotation). Never its
 * secret: changing that is its own action (VLT-06). The audit log keeps the old values.
 */
class UpdateCredential
{
    /** @param  array<string, mixed>  $attributes  From CredentialInput. */
    public function handle(User $actor, Credential $credential, array $attributes): Credential
    {
        return DB::transaction(function () use ($actor, $credential, $attributes): Credential {
            $credential->fill($attributes);

            if (! $credential->isDirty()) {
                return $credential;
            }

            $credential->updated_by = $actor->id;
            $credential->save();

            AccessLog::write($credential, $actor, CredentialAction::Updated);

            return $credential;
        });
    }
}
