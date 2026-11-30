<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clients are shared by every office and every user, so a client no longer has an
 * account manager or an office. Contracts and dues keep their own office: that is
 * where their money is attributed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['account_manager_id']);
            $table->dropForeign(['office_id']);
            $table->dropIndex(['account_manager_id', 'name']);
            $table->dropIndex(['office_id', 'name']);
            $table->dropColumn(['account_manager_id', 'office_id']);
        });
    }

    public function down(): void
    {
        // The old assignments are gone, so the restored columns stay empty.
        Schema::table('clients', function (Blueprint $table) {
            $table->foreignId('account_manager_id')->nullable()->after('notes')->constrained('users')->restrictOnDelete();
            $table->foreignId('office_id')->nullable()->after('account_manager_id')->constrained('offices')->nullOnDelete();

            $table->index(['office_id', 'name']);
            $table->index(['account_manager_id', 'name']);
        });
    }
};
