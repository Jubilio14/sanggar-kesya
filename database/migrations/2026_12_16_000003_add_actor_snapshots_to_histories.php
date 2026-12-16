<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['user_histories', 'product_histories'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Existing records remain untouched: their historical actor name is unknown.
                $table->json('actor_snapshot')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['user_histories', 'product_histories'] as $name) {
            if (DB::table($name)->whereNotNull('actor_snapshot')->exists()) {
                throw new RuntimeException('Actor snapshots exist. Preserve audit history before rollback.');
            }
        }
        foreach (['user_histories', 'product_histories'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('actor_snapshot'));
        }
    }
};
