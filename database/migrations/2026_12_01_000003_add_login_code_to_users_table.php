<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A 4-digit code a user can log in with on its own (no email). The code is
 * found by a keyed hash, which also keeps every code different.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login_code_hash', 64)->nullable()->unique()->after('password');
            $table->timestamp('login_code_set_at')->nullable()->after('login_code_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login_code_hash']);
            $table->dropColumn(['login_code_hash', 'login_code_set_at']);
        });
    }
};
