<?php

namespace App\Actions\Clients;

use App\Enums\ContractStatus;
use App\Enums\DueStatus;
use App\Models\Client;
use Illuminate\Validation\ValidationException;

/** Soft delete only, and only once nothing is running or owed. */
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

        $client->delete();
    }
}
