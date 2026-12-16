<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipt_templates', function (Blueprint $table) {
            $table->id();
            $table->string('store_name', 100);
            $table->string('store_address', 250);
            $table->string('store_phone', 50);
            $table->string('footer', 500);
            $table->text('body');
            $table->unsignedTinyInteger('paper_width');
            $table->unsignedTinyInteger('font_size');
            $table->string('alignment', 10);
            $table->unsignedBigInteger('revision');
            $table->timestamps();
        });
        Schema::create('receipt_template_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_template_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('actor_snapshot')->nullable();
            $table->string('action', 50);
            $table->json('before')->nullable();
            $table->json('after');
            $table->string('reason', 500);
            $table->timestamp('created_at');
        });
        DB::transaction(function () {
            $data = ['store_name' => 'Sanggar Kesya', 'store_address' => '', 'store_phone' => '', 'footer' => 'Terima kasih telah menyewa di Sanggar Kesya.', 'body' => <<<'TEXT'
{{ store_name }}
{{ store_address }}
{{ store_phone }}
--------------------------------
NOTA PENYEWAAN
No: {{ reference }}
Status: {{ status }}
Customer: {{ customer_name }}
HP: {{ customer_phone }}
Ambil: {{ pickup_date }}
Kembali: {{ due_date }}
Durasi: {{ days }}
--------------------------------
{{ items }}
--------------------------------
Subtotal: {{ subtotal }}
Diskon: {{ discount }}
Total sewa: {{ total }}
Metode awal: {{ payment_method }}
Denda dibayar: {{ late_fee }}
Refund: {{ refunded }}
Penerimaan bersih: {{ net }}
{{ returned_at }}
{{ footer }}
TEXT,
                'paper_width' => 58, 'font_size' => 11, 'alignment' => 'left', 'revision' => 1];
            DB::table('receipt_templates')->insert(['id' => 1, ...$data, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('receipt_template_histories')->insert(['receipt_template_id' => 1, 'actor_id' => null, 'action' => 'created', 'before' => null, 'after' => json_encode($data, JSON_THROW_ON_ERROR), 'reason' => 'Template awal sistem', 'created_at' => now()]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Template nota memiliki audit history. Gunakan migration korektif.');
    }
};
