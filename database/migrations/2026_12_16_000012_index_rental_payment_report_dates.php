<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_payments', fn (Blueprint $table) => $table->index(['created_at', 'id'], 'rental_payments_report_date_index'));
    }

    public function down(): void
    {
        Schema::table('rental_payments', fn (Blueprint $table) => $table->dropIndex('rental_payments_report_date_index'));
    }
};
