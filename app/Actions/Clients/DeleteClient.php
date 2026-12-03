<?php

namespace App\Actions\Clients;

use App\Enums\ContractStatus;
use App\Enums\DueStatus;
use App\Models\Client;
use App\Models\Credential;
use App\Models\Service;
use Illuminate\Validation\ValidationException;

/** Soft delete only, and only once nothing is running, served, owed or held in the vault. */
class DeleteClient
{
    public function handle(Client $client): void
    {
        $hasOpenDues = $client->dues()
            ->whereIn('status', [DueStatus::Pending->value, DueStatus::Partial->value])
            ->exists();
        $hasLiveContracts = $client->contracts()
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])
            ->exists();

        if ($hasOpenDues || $hasLiveContracts) {
            throw ValidationException::withMessages([
                'client' => __('This client still has open dues or live contracts. Cancel the contracts and settle or cancel the dues first.'),
            ]);
        }

        // Services of a deleted client disappear from every list, so none may still be running.
        if (Service::query()->where('client_id', $client->id)->live()->exists()) {
            throw ValidationException::withMessages([
                'client' => __('This client still has live services. End them first.'),
            ]);
        }

        // Nor credentials: they would vanish from every list with nobody to hand them over.
        if (Credential::query()->where('client_id', $client->id)->exists()) {
            throw ValidationException::withMessages([
                'client' => __('This client still has credentials in the vault. Hand them over or remove them first.'),
            ]);
        }

        $client->delete();
    }
}
