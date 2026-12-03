<?php

namespace App\Actions\Clients;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ClientLifecycle;
use App\Enums\ContractStatus;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Service;
use Illuminate\Support\Facades\DB;

/**
 * Where a client stands (architecture 4.2): active while a service is live (not ended) or a
 * contract runs, former once nothing does, prospect if nothing ever did. A change is a key
 * moment on the timeline.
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
        $services = Service::query()->where('client_id', $client->id);

        if ((clone $services)->live()->exists()
            || (clone $contracts)->whereIn('status', [ContractStatus::Active->value, ContractStatus::Paused->value])->exists()) {
            return ClientLifecycle::Active;
        }

        return $contracts->exists() || $services->exists() ? ClientLifecycle::Former : ClientLifecycle::Prospect;
    }
}
