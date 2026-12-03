<?php

namespace App\Actions\Credentials;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\CredentialAction;
use App\Models\Client;
use App\Models\Credential;
use App\Models\User;
use App\Support\Vault\AccessLog;
use App\Support\Vault\VaultCipher;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Stores a credential (VLT-05): the row, then its secret sealed against the row's id, in one
 * transaction, so no row is ever left without its ciphertext. The timeline says a credential
 * was added (vault audience); the access log says who added it.
 */
class CreateCredential
{
    public function __construct(
        private readonly VaultCipher $cipher,
        private readonly TimelineWriter $timeline,
    ) {}

    /** @param  array<string, mixed>  $attributes  From CredentialInput. */
    public function handle(User $actor, Client $client, array $attributes, #[SensitiveParameter] string $secret): Credential
    {
        return DB::transaction(function () use ($actor, $client, $attributes, $secret): Credential {
            $credential = Credential::query()->create([
                ...$attributes,
                'client_id' => $client->id,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->cipher->seal($credential, $secret);
            $credential->saveQuietly();

            AccessLog::write($credential, $actor, CredentialAction::Created);

            $this->timeline->record(
                ClientEventType::CredentialAdded,
                $client,
                $credential,
                CredentialEvent::payload($credential),
                serviceId: $credential->service_id,
                actor: $actor,
            );

            return $credential;
        });
    }
}
