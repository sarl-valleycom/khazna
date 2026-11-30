<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offices now only hold money accounts. Contracts, their dues and employees are
 * company-wide, so they no longer carry an office. Where money sits (and which
 * office a payment counts for) is decided by the account it went into.
 */
return new class extends Migration
{
    /** @var array<string, string> Each table and the column paired with office_id in its index. */
    private const TABLES = [
        'contracts' => 'status',
        'dues' => 'due_on',
        'employees' => 'status',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $indexed) {
            Schema::table($table, function (Blueprint $table) use ($indexed) {
                $table->dropForeign(['office_id']);
                $table->dropIndex(['office_id', $indexed]);
                $table->dropColumn('office_id');
            });
        }
    }

    public function down(): void
    {
        // The old offices are gone, so the restored columns stay empty.
        foreach (self::TABLES as $table => $indexed) {
            Schema::table($table, function (Blueprint $table) use ($indexed) {
                $table->foreignId('office_id')->nullable()->constrained('offices')->restrictOnDelete();
                $table->index(['office_id', $indexed]);
            });
        }
    }
};
