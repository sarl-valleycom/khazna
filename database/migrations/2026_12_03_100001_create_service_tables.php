<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Services (architecture 3.4): the catalog of what we sell, the services we run for each
 * client with their status history, and the contract lines that say what pays for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_types', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('default_cycle', 12)->nullable();
            $table->bigInteger('default_unit_amount_cents')->nullable();
            $table->string('unit_label', 20)->nullable();
            $table->foreignId('default_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->unsignedTinyInteger('warranty_months')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['kind', 'name']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            $table->foreignId('service_type_id')->constrained('service_types');
            $table->string('kind', 20);
            $table->string('reference', 12)->nullable()->unique();
            $table->string('name');
            $table->string('hostname')->nullable();
            $table->string('identifier')->nullable();
            $table->string('status', 12);
            $table->string('end_reason', 24)->nullable();
            $table->date('scheduled_end_on')->nullable();
            $table->string('scheduled_end_reason', 24)->nullable();
            $table->foreignId('replaced_by_service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->string('managed_by', 12)->default('us');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('ordered_on')->nullable();
            $table->date('started_on')->nullable();
            $table->date('activated_on')->nullable();
            $table->date('suspended_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->date('warranty_until')->nullable();
            $table->boolean('is_legacy')->default(false);
            $table->json('details')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'status']);
            $table->index(['kind', 'status']);
            $table->index('hostname');
            $table->index('identifier');
            $table->index(['assigned_to', 'status']);
            $table->index('is_legacy');
        });

        Schema::create('service_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services');
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12);
            $table->string('end_reason', 24)->nullable();
            $table->text('reason')->nullable();
            $table->date('effective_on');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['service_id', 'id']);
            $table->index(['to_status', 'effective_on']);
        });

        Schema::create('contract_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained('contracts');
            $table->foreignId('service_id')->nullable()->constrained('services');
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->bigInteger('unit_amount_cents');
            $table->bigInteger('amount_cents');
            $table->unsignedInteger('included_minutes')->nullable();
            $table->date('starts_on')->nullable();
            // The day the line stopped being billed. A line is current while this is empty or later than today.
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['contract_id', 'ends_on']);
            $table->index(['service_id', 'ends_on']);
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->string('title')->nullable()->after('type');
        });

        $this->seedCatalog();
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn('title');
        });

        Schema::dropIfExists('contract_items');
        Schema::dropIfExists('service_status_changes');
        Schema::dropIfExists('services');
        Schema::dropIfExists('service_types');
    }

    /** One entry per kind with sensible defaults (CAT-02), and the type old contracts start under. */
    private function seedCatalog(): void
    {
        $now = now();
        $rows = [
            ['domain', 'Domain name', 'yearly', 'domain', null, true],
            ['hosting', 'Shared hosting', 'yearly', 'site', null, true],
            ['email', 'Email hosting', 'yearly', 'mailbox', null, true],
            ['website', 'Website', null, 'site', 3, true],
            ['web_app', 'Web application', null, 'app', 3, true],
            ['android_app', 'Android app', null, 'app', 3, true],
            ['ios_app', 'iOS app', null, 'app', 3, true],
            ['software', 'Software subscription', 'yearly', 'licence', null, true],
            ['maintenance', 'Maintenance plan', 'yearly', null, null, true],
            ['seo_marketing', 'SEO and social media', 'monthly', null, null, true],
            ['other', 'Other service', null, null, null, true],
            // Every contract that existed before services gets one of these until it is classified (06.4).
            ['other', 'Legacy subscription', null, null, null, false],
        ];

        foreach ($rows as $position => [$kind, $name, $cycle, $unit, $warranty, $active]) {
            DB::table('service_types')->insertOrIgnore([
                'kind' => $kind,
                'name' => $name,
                'default_cycle' => $cycle,
                'unit_label' => $unit,
                'warranty_months' => $warranty,
                'active' => $active,
                'position' => $position + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
