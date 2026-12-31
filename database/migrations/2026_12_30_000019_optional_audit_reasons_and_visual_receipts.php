<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No existing audit or ledger row is rewritten. MySQL retains the append-only triggers.
        foreach (['receipt_template_histories', 'rental_setting_histories', 'rental_payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('reason', 500)->nullable()->change();
            });
        }
        if (! Schema::hasColumn('receipt_templates', 'layout_mode')) {
            Schema::table('receipt_templates', function (Blueprint $table) {
                $table->string('layout_mode', 10)->default('text');
            });
        }
        DB::transaction(function () {
            $row = DB::table('receipt_templates')->where('id', 1)->lockForUpdate()->first();
            if (! $row || $row->layout_mode === 'visual') return;
            $before = array_intersect_key((array) $row, array_flip([
                'store_name', 'store_address', 'store_phone', 'footer', 'body', 'paper_width', 'font_size', 'alignment', 'revision', 'layout_mode',
            ]));
            foreach (['paper_width', 'font_size', 'revision'] as $key) $before[$key] = (int) $before[$key];
            $after = [...$before, 'layout_mode' => 'visual', 'revision' => $before['revision'] + 1];
            // Retain the original custom text so Superadmin can switch back.
            DB::table('receipt_templates')->where('id', 1)->update([
                'layout_mode' => 'visual', 'revision' => $after['revision'], 'updated_at' => now(),
            ]);
            DB::table('receipt_template_histories')->insert([
                'receipt_template_id' => 1, 'actor_id' => null, 'actor_snapshot' => null, 'action' => 'updated',
                'before' => json_encode($before, JSON_THROW_ON_ERROR), 'after' => json_encode($after, JSON_THROW_ON_ERROR),
                'reason' => 'Sistem: format struk visual diaktifkan; template teks lama tetap tersimpan.', 'created_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Perubahan template dan audit yang tersimpan harus dipertahankan. Gunakan migration korektif.');
    }
};
