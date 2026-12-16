<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\Rental;
use App\Models\RentalHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Internal append-only cash movements, called inside the locked rental transaction. */
class RentalPaymentService
{
    public function method(?string $code): ?PaymentMethod
    {
        if ($code === null) return null;
        $method = PaymentMethod::query()->where('code', $code)->sharedLock()->first();
        if (! $method || ! $method->is_active) {
            throw ValidationException::withMessages(['payment_method' => 'Metode pembayaran tidak tersedia.']);
        }
        return $method;
    }

    public function assertSettled(Rental $rental): void
    {
        if ((int) $rental->payments()->sum('amount') !== $rental->total_amount + (int) ($rental->late_fee_settlement['paid'] ?? 0)) {
            throw ValidationException::withMessages(['revision' => 'Ledger pembayaran tidak sesuai dengan total transaksi. Hubungi Superadmin.']);
        }
    }

    public function correction(Rental $rental, int $newTotal, array $data): ?PaymentMethod
    {
        $delta = $newTotal - $rental->total_amount;
        if (isset($data['expected_total']) && (int) $data['expected_total'] !== $newTotal) {
            throw ValidationException::withMessages(['expected_total' => 'Total berubah. Periksa ulang nominal koreksi.']);
        }
        if ($delta === 0) return null;
        if (! isset($data['expected_total']) || ! ($data['payment_confirmed'] ?? false)) {
            throw ValidationException::withMessages(['payment_confirmed' => 'Konfirmasi nominal baru dan bahwa pembayaran tambahan atau refund telah dilakukan secara manual.']);
        }
        return $this->requiredMethod($data['payment_method'] ?? null);
    }

    public function requiredMethod(?string $code): PaymentMethod
    {
        return $this->method($code) ?? throw ValidationException::withMessages(['payment_method' => 'Pilih metode pembayaran atau refund.']);
    }

    public function record(Rental $rental, RentalHistory $history, string $kind, int $amount, ?PaymentMethod $method, string $reason): void
    {
        if ($amount === 0) return;
        if (DB::transactionLevel() === 0 || ! $method || (int) $history->rental_id !== (int) $rental->id) {
            throw new LogicException('Payment event requires a transaction, matching history and payment method.');
        }
        $rental->payments()->create([
            'rental_history_id' => $history->id, 'actor_id' => $history->actor_id, 'actor_snapshot' => $history->actor_snapshot,
            'payment_method_id' => $method->id, 'payment_method_snapshot' => $method->only(['ulid', 'code', 'name']),
            'kind' => $kind, 'amount' => $amount, 'reason' => $reason,
        ]);
    }
}
