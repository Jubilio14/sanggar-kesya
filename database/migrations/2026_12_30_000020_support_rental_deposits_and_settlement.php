<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Run against the V2.14a ledger before accepting any new checkout.
        // Do not manufacture receipts for inconsistent historical transactions.
        $net = DB::table('rental_payments')->groupBy('rental_id')
            ->selectRaw("rental_id, SUM(CASE WHEN kind = 'late_fee' THEN 0 ELSE amount END) AS paid");
        $cancel = DB::table('rental_histories')->where('action', 'cancelled')
            ->groupBy('rental_id')->selectRaw('rental_id, MAX(id) AS history_id');
        $invalid = DB::table('rentals as r')->leftJoinSub($net, 'p', 'p.rental_id', '=', 'r.id')
            ->leftJoinSub($cancel, 'c', 'c.rental_id', '=', 'r.id')
            ->leftJoin('rental_histories as h', 'h.id', '=', 'c.history_id')
            ->whereRaw("COALESCE(p.paid, 0) <> CASE WHEN r.status = 'cancelled' AND NOT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(h.`after`, '$.no_refund_confirmed')) = 'true', 0) THEN 0 ELSE r.total_amount END")
            ->exists();
        if ($invalid) throw new RuntimeException('Saldo historis tidak cocok dengan ledger. Jalankan pemeriksaan integritas sebelum migrasi.');

        if (! Schema::hasColumn('rentals', 'paid_amount')) {
            Schema::table('rentals', fn (Blueprint $table) => $table->unsignedBigInteger('paid_amount')->default(0));
        }
        DB::statement("UPDATE rentals r LEFT JOIN (SELECT rental_id, SUM(CASE WHEN kind = 'late_fee' THEN 0 ELSE amount END) AS paid FROM rental_payments GROUP BY rental_id) p ON p.rental_id = r.id SET r.paid_amount = COALESCE(p.paid, 0)");
        if ($this->hasCheck('rentals', 'rentals_valid_amount')) {
            DB::statement("ALTER TABLE rentals DROP CHECK rentals_valid_amount, ADD CONSTRAINT rentals_valid_amount_v2 CHECK (discount <= subtotal AND total_amount = subtotal - discount AND subtotal <= 1000000000000 AND billable_days BETWEEN 1 AND 366 AND due_date >= pickup_date AND pricing_mode IN ('fixed', 'daily') AND paid_amount <= total_amount AND (status <> 'completed' OR paid_amount = total_amount))");
        }
        // Historical entries remain NULL: cash tender/change was never recorded.
        if (! Schema::hasColumn('rental_payments', 'cash_tendered')) {
            Schema::table('rental_payments', fn (Blueprint $table) => $table->unsignedBigInteger('cash_tendered')->nullable());
        }
        if (! $this->hasCheck('rental_payments', 'rental_payments_valid_cash_tender')) {
            DB::statement("ALTER TABLE rental_payments ADD CONSTRAINT rental_payments_valid_cash_tender CHECK (cash_tendered IS NULL OR (amount > 0 AND cash_tendered >= amount AND cash_tendered <= 1000000000000 AND kind IN ('initial', 'deposit', 'settlement')))");
        }
        if ($this->hasCheck('rental_payments', 'rental_payments_valid_amount_v2')) {
            DB::statement("ALTER TABLE rental_payments DROP CHECK rental_payments_valid_amount_v2, ADD CONSTRAINT rental_payments_valid_amount_v3 CHECK ((kind IN ('initial', 'deposit', 'settlement', 'additional', 'late_fee') AND amount > 0 OR kind IN ('refund', 'cancellation_refund') AND amount < 0) AND amount BETWEEN -1000000000000 AND 1000000000000)");
        }
    }

    private function hasCheck(string $table, string $name): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $name)->exists();
    }

    public function down(): void
    {
        throw new RuntimeException('DP dan pelunasan adalah data historis. Gunakan migration korektif, bukan rollback.');
    }
};
