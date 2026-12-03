<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('kind', 12)->default('note');
            $table->text('body');
            $table->boolean('pinned')->default(false);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'kind']);
        });

        Schema::create('interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 12);
            $table->string('direction', 8);
            $table->dateTime('occurred_at');
            $table->string('summary');
            $table->text('details')->nullable();
            $table->string('outcome', 12)->nullable();
            $table->date('follow_up_on')->nullable();
            $table->foreignId('follow_up_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('follow_up_done_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'occurred_at']);
            // Named explicitly: the generated name is longer than MySQL's 64-character limit.
            $table->index(['follow_up_user_id', 'follow_up_done_at', 'follow_up_on'], 'interactions_follow_ups_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interactions');
        Schema::dropIfExists('notes');
    }
};
