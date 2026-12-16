<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('payment_methods')->select('name')->groupBy('name')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new \RuntimeException('Duplicate payment method names must be resolved before migration.');
        }
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->unique('name', 'payment_methods_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropUnique('payment_methods_name_unique');
            $table->dropColumn('sort_order');
        });
    }
};
