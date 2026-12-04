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
     * duplicated. Rows without a phone are always imported.
     *
     * @param  list<array{name: string, contact: string|null, phone: string|null, email: string|null, address: string|null, notes: string|null}>  $rows
     * @return array{imported: int, skipped: int}
     */
    public function handle(array $rows): array
    {
        return DB::transaction(function () use ($rows): array {
            $existing = Client::query()
                ->whereIn('phone', array_values(array_filter(array_column($rows, 'phone'), 'is_string')))
                ->pluck('phone')
                ->all();
            $known = array_fill_keys($existing, true);
            $imported = 0;
            $skipped = 0;

            foreach ($rows as $row) {
                $phone = $row['phone'] ?? null;

                if ($phone !== null && isset($known[$phone])) {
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

                $imported++;
            }

            return ['imported' => $imported, 'skipped' => $skipped];
        });
    }
}
