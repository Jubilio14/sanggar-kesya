<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $setting = DB::table('rental_settings')->where('id', 1)->lockForUpdate()->first();
            if (! $setting) {
                throw new RuntimeException('Pengaturan penyewaan tidak ditemukan.');
            }
            if (! $setting->late_fee_enabled && (int) $setting->late_fee_rate === 0) {
                return;
            }
            $before = [
                'late_fee_enabled' => (bool) $setting->late_fee_enabled,
                'late_fee_mode' => $setting->late_fee_mode,
                'late_fee_rate' => (int) $setting->late_fee_rate,
                'revision' => (int) $setting->revision,
                'daily_rate' => $setting->daily_rate === null ? null : (int) $setting->daily_rate,
            ];
            $after = [...$before, 'late_fee_enabled' => false, 'late_fee_rate' => 0, 'revision' => $before['revision'] + 1];
            DB::table('rental_settings')->where('id', 1)->update([...$after, 'updated_at' => now()]);
            DB::table('rental_setting_histories')->insert([
                'rental_setting_id' => 1, 'actor_id' => null, 'actor_snapshot' => null,
                'action' => 'updated', 'before' => json_encode($before, JSON_THROW_ON_ERROR),
                'after' => json_encode($after, JSON_THROW_ON_ERROR),
                'reason' => 'Sistem: denda dinonaktifkan untuk transaksi baru.', 'created_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Audit pengaturan tidak dapat dibatalkan. Gunakan migration korektif.');
    }
};
