<?php

namespace App\Actions\Clients;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Enums\ClientLifecycle;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateClient
{
    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly SyncClientTags $tags,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  From ClientAttributes.
     * @param  list<string>  $tags
     */
    public function handle(User $actor, array $attributes, array $tags = [], bool $imported = false): Client
    {
        return DB::transaction(function () use ($actor, $attributes, $tags, $imported): Client {
            $client = Client::query()->create([...$attributes, 'lifecycle' => ClientLifecycle::Prospect]);

            if ($tags !== []) {
                $this->tags->handle($client, $tags);
            }

            $this->timeline->record(ClientEventType::ClientAdded, $client, $client, [
                'name' => $client->name,
                'imported' => $imported,
            ], actor: $actor);

            return $client;
        });
    }
}
