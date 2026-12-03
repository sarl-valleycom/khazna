<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The people at a client. A person who leaves keeps their row, with the date they left. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients');
            $table->string('name');
            $table->string('job_title')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_billing')->default(false);
            $table->boolean('is_technical')->default(false);
            $table->boolean('is_decision_maker')->default(false);
            $table->string('phone', 20)->nullable();
            $table->boolean('phone_is_whatsapp')->default(false);
            $table->string('email')->nullable();
            $table->string('preferred_language', 5)->nullable();
            $table->text('notes')->nullable();
            $table->date('left_on')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['client_id', 'left_on']);
            $table->index('phone');
        });

        // A client's contact person becomes its primary contact. A phone shared by three or
        // more clients is a placeholder (production had four of them), so it is not copied.
        $placeholders = DB::table('clients')->whereNotNull('phone')
            ->select('phone')->groupBy('phone')->havingRaw('COUNT(*) >= 3')->pluck('phone')->all();

        $now = now();

        foreach (DB::table('clients')->whereNotNull('contact')->where('contact', '!=', '')->orderBy('id')->get() as $client) {
            DB::table('contacts')->insert([
                'client_id' => $client->id,
                'name' => $client->contact,
                'is_primary' => true,
                'phone' => in_array($client->phone, $placeholders, true) ? null : $client->phone,
                'email' => $client->email,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
