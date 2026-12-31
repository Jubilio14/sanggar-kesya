<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'user_histories', 'category_histories', 'product_histories', 'customer_histories',
        'rental_histories', 'payment_method_histories', 'rental_setting_histories',
        'receipt_template_histories', 'rental_payments',
    ];

    public function up(): void
    {
        // MySQL DDL commits implicitly. Validate existing rows first and make each
        // step resumable if deployment stops part-way through. Never rewrite history.
        if (DB::table('rental_payments as p')->leftJoin('rental_histories as h', 'h.id', '=', 'p.rental_history_id')
            ->where(fn ($q) => $q->whereNull('h.id')->orWhereColumn('h.rental_id', '<>', 'p.rental_id')->orWhereColumn('h.actor_id', '<>', 'p.actor_id'))->exists()) {
            throw new RuntimeException('Ledger and rental history identity mismatch. Investigate before migration.');
        }
        if (DB::table('rentals')->whereRaw("NOT (status IN ('active', 'cancelled', 'completed') AND ((status = 'completed' AND returned_at IS NOT NULL) OR (status IN ('active', 'cancelled') AND returned_at IS NULL)))")->exists()) {
            throw new RuntimeException('Invalid rental status or return timestamp. Investigate before migration.');
        }

        if (! Schema::hasIndex('rental_histories', 'rental_histories_identity_unique')) {
            Schema::table('rental_histories', function (Blueprint $table) {
                $table->unique(['id', 'rental_id', 'actor_id'], 'rental_histories_identity_unique');
            });
        }
        if (! collect(Schema::getForeignKeys('rental_payments'))->contains('name', 'rental_payments_history_identity_fk')) {
            Schema::table('rental_payments', function (Blueprint $table) {
                $table->foreign(['rental_history_id', 'rental_id', 'actor_id'], 'rental_payments_history_identity_fk')
                    ->references(['id', 'rental_id', 'actor_id'])->on('rental_histories')->restrictOnDelete()->restrictOnUpdate();
            });
        }
        $check = DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'rentals')->where('CONSTRAINT_NAME', 'rentals_valid_lifecycle')->exists();
        if (! $check) {
            DB::statement("ALTER TABLE rentals ADD CONSTRAINT rentals_valid_lifecycle CHECK (status IN ('active', 'cancelled', 'completed') AND ((status = 'completed' AND returned_at IS NOT NULL) OR (status IN ('active', 'cancelled') AND returned_at IS NULL)))");
        }

        foreach (self::TABLES as $table) {
            foreach (['UPDATE', 'DELETE'] as $event) {
                $name = $table.'_deny_'.strtolower($event);
                DB::unprepared("CREATE TRIGGER IF NOT EXISTS `$name` BEFORE $event ON `$table` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Business history is append-only'");
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Audit protection cannot be removed by rollback. Use a reviewed corrective migration.');
    }
};
