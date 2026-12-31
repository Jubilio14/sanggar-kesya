<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Legacy rental_price belongs to the previous stock-based workflow and must not become an override.
        if (! Schema::hasColumn('products', 'daily_rate_override')) {
            Schema::table('products', fn (Blueprint $table) => $table->unsignedBigInteger('daily_rate_override')->nullable());
        }
        if (! Schema::hasColumn('products', 'image_path')) {
            Schema::table('products', fn (Blueprint $table) => $table->string('image_path', 255)->nullable());
        }
        if (! DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'products')->where('CONSTRAINT_NAME', 'products_valid_daily_rate_override')->exists()) {
            DB::statement('ALTER TABLE products ADD CONSTRAINT products_valid_daily_rate_override CHECK (daily_rate_override IS NULL OR daily_rate_override BETWEEN 1 AND 1000000000)');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Harga dan foto katalog memiliki riwayat audit. Gunakan migration korektif, bukan rollback destruktif.');
    }
};
