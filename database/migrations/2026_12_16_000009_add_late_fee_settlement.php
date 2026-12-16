<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Preserve all prior rental and ledger records, including completed legacy rentals.
        if (! Schema::hasColumn('rentals', 'late_fee_settlement')) {
            Schema::table('rentals', function (Blueprint $table) {
                $table->json('late_fee_settlement')->nullable();
            });
        }
        DB::statement("ALTER TABLE rental_payments DROP CHECK rental_payments_valid_amount, ADD CONSTRAINT rental_payments_valid_amount_v2 CHECK ((kind IN ('initial', 'additional', 'late_fee') AND amount > 0 OR kind IN ('refund', 'cancellation_refund') AND amount < 0) AND amount BETWEEN -1000000000000 AND 1000000000000)");
    }

    public function down(): void
    {
        throw new RuntimeException('Penyelesaian denda adalah data historis. Gunakan migration korektif.');
    }
};
