<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // The previous stock and price columns are retained as historical data only.
        // No rental, ledger entry or history is rewritten.
        if (! Schema::hasColumn('rental_settings', 'daily_rate')) {
            Schema::table('rental_settings', fn (Blueprint $table) => $table->unsignedBigInteger('daily_rate')->nullable());
        }
        if (! Schema::hasColumn('rentals', 'daily_rate')) {
            Schema::table('rentals', fn (Blueprint $table) => $table->unsignedBigInteger('daily_rate')->nullable());
        }
        foreach (['rental_settings', 'rentals'] as $table) {
            $constraint = $table.'_valid_daily_rate';
            if (! DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', $table)->where('CONSTRAINT_NAME', $constraint)->exists()) {
                DB::statement("ALTER TABLE `$table` ADD CONSTRAINT `$constraint` CHECK (daily_rate IS NULL OR daily_rate BETWEEN 1 AND 1000000000)");
            }
        }
        if (! Schema::hasColumn('rental_items', 'ulid')) {
            Schema::table('rental_items', fn (Blueprint $table) => $table->ulid('ulid')->nullable());
        }
        if (! Schema::hasColumn('rental_items', 'notes')) {
            Schema::table('rental_items', fn (Blueprint $table) => $table->string('notes', 500)->nullable());
        }
        DB::table('rental_items')->whereNull('ulid')->select('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('rental_items')->where('id', $row->id)->whereNull('ulid')->update(['ulid' => (string) Str::ulid()]);
            }
        });
        if (! Schema::hasIndex('rental_items', 'rental_items_ulid_unique')) {
            Schema::table('rental_items', fn (Blueprint $table) => $table->unique('ulid'));
        }
        DB::statement('ALTER TABLE rental_items MODIFY COLUMN ulid CHAR(26) NOT NULL');
        // The old composite index may support the rental foreign key. Add its replacement first.
        if (! Schema::hasIndex('rental_items', 'rental_items_rental_id_index')) {
            Schema::table('rental_items', fn (Blueprint $table) => $table->index('rental_id'));
        }
        if (Schema::hasIndex('rental_items', 'rental_items_rental_id_product_id_unique')) {
            Schema::table('rental_items', fn (Blueprint $table) => $table->dropUnique(['rental_id', 'product_id']));
        }
    }

    public function down(): void
    {
        throw new RuntimeException('V2 rental lines can share a product and have independent notes. Use a corrective migration, not a destructive rollback.');
    }
};
