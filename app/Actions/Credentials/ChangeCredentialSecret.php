<?php

namespace App\Actions\Credentials;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\CredentialAction;
use App\Models\Credential;
use App\Models\User;
use App\Support\AlgerianDate;
use App\Support\Vault\AccessLog;
use App\Support\Vault\VaultCipher;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * "Change secret" (VLT-06): seals the new value, sets rotated_at, which restarts the rotation
 * period (VLT-13), and writes credential.rotated. The old value is not kept.
 */
class ChangeCredentialSecret
{
    public function __construct(
        private readonly VaultCipher $cipher,
        private readonly TimelineWriter $timeline,
    ) {}

    public function handle(User $actor, Credential $credential, #[SensitiveParameter] string $secret): Credential
    {
        return DB::transaction(function () use ($actor, $credential, $secret): Credential {
            $credential = Credential::query()->lockForUpdate()->findOrFail($credential->id);

            $this->cipher->seal($credential, $secret);
            $credential->forceFill([
                'rotated_at' => AlgerianDate::now()->utc(),
                'updated_by' => $actor->id,
            ])->save();

            AccessLog::write($credential, $actor, CredentialAction::Rotated);

            $this->timeline->record(
                ClientEventType::CredentialRotated,
                $credential->client_id,
                $credential,
                CredentialEvent::payload($credential),
                serviceId: $credential->service_id,
                actor: $actor,
            );

            return $credential;
        });
    }
}
