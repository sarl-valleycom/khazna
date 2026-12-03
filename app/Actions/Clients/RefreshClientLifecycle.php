<?php

namespace App\Actions\Clients;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ClientLifecycle;
use App\Enums\ContractStatus;
use App\Models\Client;
use App\Models\Contract;
use Illuminate\Support\Facades\DB;

/**
 * Where a client stands: active while something runs for them, former once nothing does,
 * prospect if nothing ever did. Contracts decide it until services arrive (phase 06).
 * A change is a key moment on the timeline.
 */
class RefreshClientLifecycle
{
    public function __construct(private readonly TimelineWriter $timeline) {}

    public function handle(Client|int $client): ClientLifecycle
    {
        $clientId = $client instanceof Client ? $client->id : $client;

        return DB::transaction(function () use ($clientId): ClientLifecycle {
            $client = Client::query()->lockForUpdate()->findOrFail($clientId);
            $next = $this->compute($client);

            if ($client->lifecycle !== $next) {
                $previous = $client->lifecycle;
                $client->lifecycle = $next;
                $client->save();

                $this->timeline->record(ClientEventType::ClientLifecycleChanged, $client, $client, [
                    'from' => $previous->value,
                    'to' => $next->value,
                ]);
            }

            return $next;
        });
    }

    public function compute(Client $client): ClientLifecycle
    {
        $contracts = Contract::query()->where('client_id', $client->id);

        if ((clone $contracts)->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])->exists()) {
            return ClientLifecycle::Active;
        }

        return $contracts->exists() ? ClientLifecycle::Former : ClientLifecycle::Prospect;
    }
}
