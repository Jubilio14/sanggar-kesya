<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Keep existing category records, history and product associations intact.
        // New products no longer require a category.
        $duplicate = DB::table('products')
            ->select('name')
            ->groupBy('name')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicate) {
            throw new RuntimeException('Nama barang duplikat antar kategori. Ubah nama barang agar unik sebelum menjalankan migration ini. Data tidak dihapus.');
        }

        DB::statement('ALTER TABLE products MODIFY COLUMN category_id BIGINT UNSIGNED NULL, ADD UNIQUE INDEX products_name_unique (name)');
    }

    public function down(): void
    {
        if (DB::table('products')->whereNull('category_id')->exists()) {
            throw new RuntimeException('Ada barang tanpa kategori. Rollback membutuhkan pemetaan kategori terlebih dahulu. Data tidak dihapus.');
        }

        DB::statement('ALTER TABLE products DROP INDEX products_name_unique, MODIFY COLUMN category_id BIGINT UNSIGNED NOT NULL');
    }
};
