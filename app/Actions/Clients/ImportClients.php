<?php

namespace App\Actions\Clients;

use App\Actions\Timeline\TimelineWriter;
use App\Enums\ClientEventType;
use App\Models\Client;
use Illuminate\Support\Facades\DB;

class ImportClients
{
    /**
     * Insert the previewed rows in one transaction. A phone that has appeared
     * since the preview (another import, a manual client) is skipped rather than
     * duplicated, and so is a row without a phone whose name has.
     *
     * @param  list<array{name: string, contact: string|null, phone: string|null, email: string|null, address: string|null, notes: string|null}>  $rows
     * @return array{imported: int, skipped: int}
     */
    public function handle(array $rows): array
    {
        return DB::transaction(function () use ($rows): array {
            $known = [];
            $knownNames = [];

            // In batches, like the preview: a large file would pass too many values at once.
            foreach (array_chunk(array_values(array_filter(array_column($rows, 'phone'), 'is_string')), 500) as $phones) {
                foreach (Client::query()->whereIn('phone', $phones)->pluck('phone') as $phone) {
                    $known[$phone] = true;
                }
            }

            foreach (array_chunk(array_column(array_filter($rows, fn (array $row): bool => $row['phone'] === null), 'name'), 500) as $names) {
                foreach (Client::query()->whereIn('name', $names)->pluck('name') as $name) {
                    $knownNames[ParseClientCsv::nameKey($name)] = true;
                }
            }

            $imported = 0;
            $skipped = 0;

            foreach ($rows as $row) {
                $phone = $row['phone'] ?? null;
                $nameKey = ParseClientCsv::nameKey($row['name']);

                if ($phone !== null ? isset($known[$phone]) : isset($knownNames[$nameKey])) {
                    $skipped++;

                    continue;
                }

                $client = Client::query()->create($row);
                app(TimelineWriter::class)->record(ClientEventType::ClientAdded, $client, $client, [
                    'name' => $client->name,
                    'imported' => true,
                ]);

                if ($phone !== null) {
                    $known[$phone] = true;
                }

                $knownNames[$nameKey] = true;
                $imported++;
            }

            return ['imported' => $imported, 'skipped' => $skipped];
        });
    }
}
