<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 07 (architecture 3.1 and 3.4): where a renewal stands on its due, the technical
 * deadlines of each service, the monitors that check them, and in-app notifications with
 * each user's preferences. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dues', function (Blueprint $table) {
            $table->string('renewal_state', 12)->nullable()->after('status');
            $table->timestamp('renewal_state_at')->nullable()->after('renewal_state');
            $table->string('renewal_decline_reason', 20)->nullable()->after('renewal_state_at');

            $table->index(['renewal_state', 'renewal_state_at']);
        });

        Schema::create('service_deadlines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services');
            $table->string('kind', 20);
            $table->string('label');
            $table->date('due_on');
            $table->string('recurs', 8)->default('none');
            $table->string('source', 8)->default('manual');
            $table->string('status', 10)->default('open');
            $table->date('handled_on')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('handled_note')->nullable();
            $table->foreignId('next_deadline_id')->nullable()->constrained('service_deadlines')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'due_on']);
            $table->index(['service_id', 'status']);
        });

        Schema::create('monitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services');
            $table->string('kind', 20);
            $table->string('target');
            $table->json('expected')->nullable();
            $table->unsignedInteger('interval_minutes');
            $table->boolean('enabled')->default(true);
            $table->string('status', 10)->default('unknown');
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            // When it is next due: the dispatcher picks due monitors in SQL, soonest first.
            $table->timestamp('next_check_at')->nullable();
            $table->timestamp('last_changed_at')->nullable();
            $table->json('last_value')->nullable();
            $table->timestamps();

            $table->index(['enabled', 'next_check_at']);
            $table->index(['service_id', 'kind']);
            $table->index('status');
        });

        Schema::create('monitor_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monitor_id')->constrained('monitors')->cascadeOnDelete();
            $table->timestamp('checked_at');
            $table->string('status', 10);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->json('value')->nullable();

            $table->index(['monitor_id', 'checked_at']);
            $table->index('checked_at');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            // The same thing is never notified twice to the same person ("deadline:12:7d").
            $table->string('dedupe_key', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
            $table->unique(['notifiable_type', 'notifiable_id', 'dedupe_key']);
            $table->index('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable();
            $table->timestamp('digest_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['notification_preferences', 'digest_sent_at']);
        });

        Schema::dropIfExists('notifications');
        Schema::dropIfExists('monitor_results');
        Schema::dropIfExists('monitors');
        Schema::dropIfExists('service_deadlines');

        Schema::table('dues', function (Blueprint $table) {
            $table->dropIndex(['renewal_state', 'renewal_state_at']);
            $table->dropColumn(['renewal_state', 'renewal_state_at', 'renewal_decline_reason']);
        });
    }
};
