<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('late_fee_enabled')->default(false);
            $table->string('late_fee_mode', 20)->default('transaction');
            $table->unsignedBigInteger('late_fee_rate')->default(0);
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE rental_settings ADD CONSTRAINT rental_settings_valid_policy CHECK (late_fee_mode IN ('transaction', 'item') AND late_fee_rate <= 1000000000 AND (late_fee_enabled = 0 OR late_fee_rate > 0) AND revision >= 1)");
        Schema::create('rental_setting_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_setting_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('actor_snapshot')->nullable();
            $table->string('action', 50);
            $table->json('before')->nullable();
            $table->json('after');
            $table->string('reason', 500);
            $table->timestamp('created_at');
            $table->index(['rental_setting_id', 'created_at']);
        });
        Schema::table('rentals', function (Blueprint $table) {
            // Existing rentals have no agreed policy; never backfill the current rate.
            $table->json('late_fee_snapshot')->nullable();
        });
        DB::transaction(function () {
            $data = ['late_fee_enabled' => false, 'late_fee_mode' => 'transaction', 'late_fee_rate' => 0, 'revision' => 1];
            DB::table('rental_settings')->insert(['id' => 1, ...$data, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('rental_setting_histories')->insert([
                'rental_setting_id' => 1, 'actor_id' => null, 'actor_snapshot' => null,
                'action' => 'created', 'before' => null, 'after' => json_encode($data, JSON_THROW_ON_ERROR),
                'reason' => 'Kebijakan awal sistem: denda nonaktif.', 'created_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Pengaturan penyewaan memiliki audit history. Gunakan migration korektif.');
    }
};
