<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 05: a real client profile. Every new column is nullable or has a default, so the
 * existing clients keep working; the Data quality page lists what is missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('code', 12)->nullable()->unique()->after('id');
            $table->string('kind', 12)->default('company')->after('code');
            $table->string('legal_name')->nullable()->after('name');
            $table->string('lifecycle', 12)->default('prospect')->after('legal_name');
            $table->date('client_since')->nullable()->after('lifecycle');
            $table->string('client_since_precision', 8)->nullable()->after('client_since');
            $table->string('source', 20)->nullable()->after('client_since_precision');
            $table->foreignId('referred_by_client_id')->nullable()->after('source')->constrained('clients')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->after('referred_by_client_id')->constrained('clients')->nullOnDelete();
            $table->string('industry')->nullable()->after('parent_id');
            $table->string('wilaya', 64)->nullable()->after('address');
            $table->string('city')->nullable()->after('wilaya');
            $table->string('website')->nullable()->after('city');
            $table->string('preferred_language', 2)->default('fr')->after('website');
            $table->string('nif', 32)->nullable()->after('preferred_language');
            $table->string('nis', 32)->nullable()->after('nif');
            $table->string('rc', 32)->nullable()->after('nis');
            $table->string('ai', 32)->nullable()->after('rc');
            $table->string('rib', 32)->nullable()->after('ai');

            $table->index('lifecycle');
            $table->index('nif');
        });

        // The main phone becomes optional: people's numbers move to contacts, and a made-up
        // number is worse than none.
        Schema::table('clients', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->change();
        });

        // Codes follow the id, so the 32 existing clients get C-0001 to C-0032.
        foreach (DB::table('clients')->orderBy('id')->pluck('id') as $id) {
            DB::table('clients')->where('id', $id)->update(['code' => sprintf('C-%04d', $id)]);
        }

        // Lifecycle from contracts (services arrive in phase 06): live contract = active,
        // only ended ones = former, none = prospect. Kept up to date by RefreshClientLifecycle.
        $live = DB::table('contracts')->whereNotNull('client_id')->whereNull('deleted_at')
            ->whereIn('status', ['active', 'paused'])->distinct()->pluck('client_id');
        $any = DB::table('contracts')->whereNotNull('client_id')->whereNull('deleted_at')
            ->distinct()->pluck('client_id');

        DB::table('clients')->whereIn('id', $any)->update(['lifecycle' => 'former']);
        DB::table('clients')->whereIn('id', $live)->update(['lifecycle' => 'active']);
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['referred_by_client_id']);
            $table->dropForeign(['parent_id']);
            $table->dropIndex(['lifecycle']);
            $table->dropIndex(['nif']);
            $table->dropUnique(['code']);
            $table->dropColumn([
                'code', 'kind', 'legal_name', 'lifecycle', 'client_since', 'client_since_precision',
                'source', 'referred_by_client_id', 'parent_id', 'industry', 'wilaya', 'city',
                'website', 'preferred_language', 'nif', 'nis', 'rc', 'ai', 'rib',
            ]);
        });
    }
};
