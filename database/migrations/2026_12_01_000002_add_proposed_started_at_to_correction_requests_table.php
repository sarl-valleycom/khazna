<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An employee can now ask to move the start of a session too (a forgotten
 * check-in). Empty means the request keeps the session's start.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('correction_requests', function (Blueprint $table) {
            $table->dateTime('proposed_started_at')->nullable()->after('employee_id');
        });
    }

    public function down(): void
    {
        Schema::table('correction_requests', function (Blueprint $table) {
            $table->dropColumn('proposed_started_at');
        });
    }
};
