<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The client timeline: one append-only row per thing that happened, written by the action
 * that did it, in the same transaction. occurred_at is when it happened (business time,
 * possibly years before Khazna); created_at is when it was recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            // Services arrive in phase 06; the column exists now so events never need rewriting.
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('type', 64);
            $table->string('category', 16);
            $table->string('audience', 12);
            $table->unsignedTinyInteger('importance');
            $table->nullableMorphs('subject');
            $table->dateTime('occurred_at');
            $table->string('occurred_precision', 8)->default('exact');
            $table->string('actor_type', 8);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('summary');
            $table->json('payload')->nullable();
            $table->boolean('pinned')->default(false);
            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamp('redacted_at')->nullable();
            $table->foreignId('redacted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['client_id', 'occurred_at', 'id']);
            $table->index(['service_id', 'occurred_at', 'id']);
            $table->index(['type', 'occurred_at']);
            $table->index(['client_id', 'pinned']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_events');
    }
};
