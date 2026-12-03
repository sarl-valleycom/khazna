<?php

namespace App\Actions\Credentials;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\CredentialAction;
use App\Models\Credential;
use App\Models\User;
use App\Support\Vault\AccessLog;
use Illuminate\Support\Facades\DB;

/**
 * Removes a credential (soft delete, credential.removed): when it is no longer ours to hold,
 * after a service ends (VLT-15) or once it was handed over to the client (VLT-16). Its access
 * history stays.
 */
class RemoveCredential
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    public function handle(User $actor, Credential $credential, bool $handedOver = false, ?string $note = null): void
    {
        DB::transaction(function () use ($actor, $credential, $handedOver, $note): void {
            $credential = Credential::query()->lockForUpdate()->find($credential->id);

            // Removed meanwhile, by someone else.
            if ($credential === null) {
                return;
            }

            $credential->forceFill(['updated_by' => $actor->id])->saveQuietly();
            $credential->delete();

            $note = $note !== null && trim($note) !== '' ? trim($note) : null;
            AccessLog::write($credential, $actor, CredentialAction::Deleted, $note ?? ($handedOver ? 'handover' : null));

            $this->timeline->record(
                ClientEventType::CredentialRemoved,
                $credential->client_id,
                $credential,
                [
                    ...CredentialEvent::payload($credential),
                    ...($handedOver ? ['handover' => true] : []),
                    ...($note !== null ? ['note' => $note] : []),
                ],
                serviceId: $credential->service_id,
                actor: $actor,
            );
        });
    }

    /**
     * Removes every credential of a service, when it ends and the person chose to (VLT-15).
     *
     * @return int How many were removed.
     */
    public function forService(User $actor, int $serviceId): int
    {
        $credentials = Credential::query()->where('service_id', $serviceId)->orderBy('id')->get();

        foreach ($credentials as $credential) {
            $this->handle($actor, $credential, note: __('The service ended.'));
        }

        return $credentials->count();
    }
}
