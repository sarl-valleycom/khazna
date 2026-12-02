<?php

namespace App\Actions\Clients;

use App\Models\Client;
use App\Models\Tag;

/** Sets a client's tags by name, creating the ones that do not exist yet. */
class SyncClientTags
{
    /**
     * @param  list<string>  $names
     */
    public function handle(Client $client, array $names): void
    {
        $ids = collect($names)
            ->map(fn (string $name): string => trim($name))
            ->filter()
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->map(fn (string $name): int => Tag::query()->firstOrCreate(['name' => $name])->id)
            ->values()
            ->all();

        $client->tags()->sync($ids);
    }
}
