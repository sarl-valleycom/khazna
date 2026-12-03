<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 08 (architecture 3.1): the credentials vault. A secret is stored only as AES-256-GCM
 * ciphertext made with VAULT_KEY, never in plain text; every reveal and every refusal leaves
 * an access-log row that is never edited. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // vault.use for people other than the owner (08.3).
            $table->boolean('vault_access')->default(false)->after('active');
        });

        Schema::create('credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            $table->foreignId('service_id')->nullable()->constrained('services');
            $table->string('label');
            $table->string('kind', 20);
            $table->string('url', 500)->nullable();
            $table->string('username')->nullable();
            // {"id": <this row>, "v": <secret>}, encrypted. Null only for the instant between
            // the row's insert and its encryption, inside one transaction. Medium: a 16000
            // character multibyte note grows to about 80 KB once encrypted, past TEXT's 64 KB.
            $table->mediumText('secret_ciphertext')->nullable();
            $table->unsignedSmallInteger('key_version')->nullable();
            $table->string('owner', 10)->default('us');
            $table->string('sensitivity', 10)->default('normal');
            $table->unsignedSmallInteger('rotate_every_days')->nullable();
            $table->timestamp('rotated_at')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'deleted_at']);
            $table->index(['service_id', 'deleted_at']);
            $table->index('key_version');
        });

        Schema::create('credential_access_logs', function (Blueprint $table) {
            $table->id();
            // Restrict: a person or credential with access history is never hard-deleted.
            $table->foreignId('credential_id')->constrained('credentials')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 10);
            // Why the person needed it (required for high sensitivity), or why it was refused.
            $table->string('reason', 500)->nullable();
            $table->string('denial', 20)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at');

            $table->index(['user_id', 'action', 'created_at']);
            $table->index(['credential_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credential_access_logs');
        Schema::dropIfExists('credentials');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('vault_access');
        });
    }
};
