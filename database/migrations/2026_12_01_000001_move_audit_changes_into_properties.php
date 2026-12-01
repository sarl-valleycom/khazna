<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The audit log library went back from spatie/laravel-activitylog 5 to 4 so the
 * app runs on PHP 8.3. Version 4 keeps what changed inside `properties`
 * ("attributes" and "old") instead of an `attribute_changes` column, and writes a
 * `batch_uuid` on every row. Existing rows are carried over, so no history is lost.
 *
 * This runs on the table directly: the Activity model is append-only and refuses
 * updates, which is right for the application but not for a format change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->uuid('batch_uuid')->nullable()->after('properties');
        });

        DB::table('activity_log')
            ->whereNotNull('attribute_changes')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $changes = $this->decode($row->attribute_changes);
                    $properties = $this->decode($row->properties);

                    foreach (['attributes', 'old'] as $key) {
                        if (array_key_exists($key, $changes)) {
                            $properties[$key] = $changes[$key];
                        }
                    }

                    DB::table('activity_log')->where('id', $row->id)->update([
                        'properties' => json_encode($properties === [] ? new stdClass : $properties),
                    ]);
                }
            });

        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropColumn('attribute_changes');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->json('attribute_changes')->nullable()->after('causer_id');
        });

        DB::table('activity_log')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $properties = $this->decode($row->properties);
                    $changes = array_intersect_key($properties, array_flip(['attributes', 'old']));

                    if ($changes === []) {
                        continue;
                    }

                    $rest = array_diff_key($properties, $changes);

                    DB::table('activity_log')->where('id', $row->id)->update([
                        'attribute_changes' => json_encode($changes),
                        'properties' => json_encode($rest === [] ? [] : $rest),
                    ]);
                }
            });

        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropColumn('batch_uuid');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(?string $json): array
    {
        if ($json === null || $json === '') {
            return [];
        }

        $value = json_decode($json, true);

        return is_array($value) ? $value : [];
    }
};
