<?php

use App\Support\Legacy\LegacyServices;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One line per existing contract, and one legacy service per client contract, to be
 * classified on the Classify screen (LEG-01). Contract amounts, dues, payments and the
 * ledger stay exactly as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        LegacyServices::run();
    }

    public function down(): void
    {
        DB::table('contract_items')->delete();
        DB::table('service_status_changes')->delete();
        DB::table('services')->update(['replaced_by_service_id' => null]);
        DB::table('services')->delete();
    }
};
