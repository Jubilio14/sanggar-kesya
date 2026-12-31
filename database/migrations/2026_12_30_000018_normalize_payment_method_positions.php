<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('payment_methods')->orderBy('id')->lockForUpdate()->first();
            $methods = DB::table('payment_methods')->orderBy('sort_order')->orderBy('name')->orderBy('id')->lockForUpdate()->get();
            if ($methods->count() > 9999) {
                throw new RuntimeException('Jumlah metode pembayaran melebihi batas urutan.');
            }
            foreach ($methods as $index => $method) {
                $position = $index + 1;
                if ((int) $method->sort_order === $position) continue;
                $before = [
                    'ulid' => $method->ulid, 'code' => $method->code, 'name' => $method->name,
                    'is_active' => (bool) $method->is_active, 'sort_order' => (int) $method->sort_order,
                ];
                $after = [...$before, 'sort_order' => $position];
                DB::table('payment_methods')->where('id', $method->id)->update([
                    'sort_order' => $position, 'updated_at' => now(),
                ]);
                DB::table('payment_method_histories')->insert([
                    'payment_method_id' => $method->id, 'actor_id' => null, 'actor_snapshot' => null,
                    'action' => 'updated', 'before' => json_encode($before, JSON_THROW_ON_ERROR),
                    'after' => json_encode($after, JSON_THROW_ON_ERROR),
                    'reason' => 'Sistem: penyesuaian urutan metode pembayaran.', 'created_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Urutan dan audit transaksi harus dipertahankan. Gunakan migration korektif.');
    }
};
