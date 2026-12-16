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
        // Preflight existing data before MySQL's non-transactional DDL.
        $this->legacyEntries(false);
        Schema::create('rental_payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('rental_id')->constrained()->restrictOnDelete();
            $table->foreignId('rental_history_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->json('actor_snapshot');
            $table->foreignId('payment_method_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('payment_method_snapshot')->nullable();
            $table->string('kind', 30);
            $table->bigInteger('amount'); // Positive receipt, negative refund.
            $table->string('reason', 500);
            $table->boolean('imported')->default(false);
            $table->timestamp('created_at');
            $table->index(['rental_id', 'created_at']);
        });
        DB::statement("ALTER TABLE rental_payments ADD CONSTRAINT rental_payments_valid_amount CHECK ((kind IN ('initial', 'additional') AND amount > 0 OR kind IN ('refund', 'cancellation_refund') AND amount < 0) AND amount BETWEEN -1000000000000 AND 1000000000000)");
        DB::transaction(fn () => $this->legacyEntries(true));
    }

    private function legacyEntries(bool $insert): void
    {
        DB::table('rentals')->orderBy('id')->chunkById(200, function ($rentals) use ($insert) {
            foreach ($rentals as $rental) {
                if ((int) $rental->total_amount === 0) continue;
                $history = DB::table('rental_histories')->where('rental_id', $rental->id)->where('action', 'created')->sole();
                $snapshot = json_decode($history->after ?? '{}', true, 512, JSON_THROW_ON_ERROR);
                if (! $rental->paid_at || ! $history->actor_snapshot || (int) ($snapshot['total_amount'] ?? -1) !== (int) $rental->total_amount || ! $rental->payment_method_snapshot) {
                    throw new RuntimeException('Data pembayaran lama tidak konsisten untuk rental '.$rental->id.'. Periksa audit sebelum migrasi.');
                }
                $this->entry($insert, $rental, $history, 'initial', (int) $rental->total_amount, $rental->payment_method_id, $rental->payment_method_snapshot, 'Pelunasan awal dari catatan transaksi lama.', $rental->paid_at);
                if ($rental->status === 'cancelled') {
                    $cancel = DB::table('rental_histories')->where('rental_id', $rental->id)->where('action', 'cancelled')->sole();
                    $after = json_decode($cancel->after ?? '{}', true, 512, JSON_THROW_ON_ERROR);
                    if (! $cancel->actor_snapshot || ($after['refund_confirmed'] ?? false) !== true || (int) ($after['refund_amount'] ?? -1) !== (int) $rental->total_amount) {
                        throw new RuntimeException('Refund lama belum dapat dibuktikan dari audit rental '.$rental->id.'.');
                    }
                    // Historical cancellation recorded confirmation, but not refund method.
                    $this->entry($insert, $rental, $cancel, 'cancellation_refund', -(int) $rental->total_amount, null, null, $cancel->reason ?: 'Refund pembatalan dikonfirmasi pada audit lama.', $cancel->created_at);
                }
            }
        });
    }

    private function entry(bool $insert, object $rental, object $history, string $kind, int $amount, ?int $methodId, ?string $methodSnapshot, string $reason, string $time): void
    {
        if (! $insert) return;
        DB::table('rental_payments')->insert([
            'ulid' => (string) Str::ulid(), 'rental_id' => $rental->id, 'rental_history_id' => $history->id,
            'actor_id' => $history->actor_id, 'actor_snapshot' => $history->actor_snapshot,
            'payment_method_id' => $methodId, 'payment_method_snapshot' => $methodSnapshot,
            'kind' => $kind, 'amount' => $amount, 'reason' => $reason, 'imported' => true, 'created_at' => $time,
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('Ledger pembayaran tidak boleh dihapus melalui rollback destruktif.');
    }
};
