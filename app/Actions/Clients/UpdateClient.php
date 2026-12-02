<?php

namespace App\Actions\Clients;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateClient
{
    /** Shown on the timeline by name only: values (legal identifiers, phones) stay in the audit log. */
    private const TRACKED = [
        'name', 'legal_name', 'kind', 'parent_id', 'phone', 'email', 'address', 'wilaya', 'city',
        'website', 'client_since', 'source', 'referred_by_client_id', 'nif', 'nis', 'rc', 'ai', 'rib',
    ];

    public function __construct(
        private readonly TimelineWriter $timeline,
        private readonly SyncClientTags $tags,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  From ClientAttributes.
     * @param  list<string>|null  $tags  Null leaves the tags as they are.
     */
    public function handle(User $actor, Client $client, array $attributes, ?array $tags = null): Client
    {
        return DB::transaction(function () use ($actor, $client, $attributes, $tags): Client {
            $client = Client::query()->lockForUpdate()->findOrFail($client->id);
            $client->fill($attributes);
            $changed = array_values(array_intersect(self::TRACKED, array_keys($client->getDirty())));
            $client->save();

            if ($tags !== null) {
                $this->tags->handle($client, $tags);
            }

            if ($changed !== []) {
                $this->timeline->record(ClientEventType::ClientUpdated, $client, $client, [
                    'fields' => array_map(fn (string $field): string => match ($field) {
                        'nif', 'nis', 'rc', 'ai', 'rib' => strtoupper($field),
                        'parent_id' => 'group',
                        'referred_by_client_id' => 'referred by',
                        default => $field,
                    }, $changed),
                ], actor: $actor);
            }

            return $client;
        });
    }
}
