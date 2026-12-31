<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\Rental;
use App\Models\RentalHistory;
use App\Models\User;
use App\Support\RentalAuditSnapshot;
use App\Support\ActorAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;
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
        // The caller holds the rental write lock. A locking read also avoids an
        // old REPEATABLE READ snapshot when the operation is nested in a transaction.
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Ledger reconciliation requires a transaction.');
        }
        $entries = $rental->payments()->sharedLock()->get(['kind', 'amount']);
        $rentalNet = (int) $entries->where('kind', '!=', 'late_fee')->sum('amount');
        $feeNet = (int) $entries->where('kind', 'late_fee')->sum('amount');
        $expectedRental = (int) $rental->paid_amount;
        if ($rental->status === 'cancelled') {
            $cancellation = $rental->histories()->where('action', 'cancelled')->latest('id')->sharedLock()->first();
            $snapshot = $cancellation?->after ?? [];
            // Legacy cancellations returned the full balance. New cancellations
            // keep it, with an explicit immutable audit marker and amount.
            $retained = ($snapshot['no_refund_confirmed'] ?? false) === true;
            $expectedRental = $retained ? (int) $rental->paid_amount : 0;
            if (! $cancellation || ($retained && ($snapshot['retained_amount'] ?? null) !== $expectedRental)) {
                throw ValidationException::withMessages(['revision' => 'Riwayat pembatalan tidak sesuai dengan saldo transaksi. Hubungi Superadmin.']);
            }
        }
        if ($rentalNet !== $expectedRental || $rentalNet !== (int) $rental->paid_amount || $rentalNet < 0 || $rentalNet > $rental->total_amount || ($rental->status === 'completed' && $rentalNet !== $rental->total_amount) || $feeNet !== (int) ($rental->late_fee_settlement['paid'] ?? 0)) {
            throw ValidationException::withMessages(['revision' => 'Ledger pembayaran tidak sesuai dengan total transaksi. Hubungi Superadmin.']);
        }
    }

    public function correction(Rental $rental, int $newTotal, array $data): ?PaymentMethod
    {
        $delta = $this->correctionDelta($rental, $newTotal);
        if (isset($data['expected_total']) && (int) $data['expected_total'] !== $newTotal) {
            throw ValidationException::withMessages(['expected_total' => 'Total berubah. Periksa ulang nominal koreksi.']);
        }
        if ($delta === 0) return null;
        if (! isset($data['expected_total']) || ! ($data['payment_confirmed'] ?? false)) {
            throw ValidationException::withMessages(['payment_confirmed' => 'Konfirmasi nominal baru dan bahwa pembayaran tambahan atau refund telah dilakukan secara manual.']);
        }
        return $this->requiredMethod($data['payment_method'] ?? null);
    }

    public function correctionDelta(Rental $rental, int $newTotal): int
    {
        $paid = (int) $rental->paid_amount;
        $target = $paid === $rental->total_amount ? $newTotal : min($paid, $newTotal);
        return $target - $paid;
    }

    public static function settlementRules(): array
    {
        return [
            'expected_balance' => ['nullable', 'integer', 'between:1,1000000000000'],
            'settlement_method' => ['nullable', 'string', 'max:40'],
            'settlement_confirmed' => ['sometimes', 'boolean'],
            'settlement_cash_tendered' => ['nullable', 'integer', 'between:1,1000000000000'],
        ];
    }

    public function settle(User $actor, Rental $rental, array $input): Rental
    {
        $data = Validator::make($input, [
            'revision' => ['required', 'integer', 'min:1'],
            ...self::settlementRules(),
            ...\App\Support\RentalData::serverOwnedRules(),
        ])->validate();
        return DB::transaction(function () use ($actor, $rental, $data) {
            $actor = ActorAuthorization::lock($actor);
            if (! $actor->is_active) throw new AuthorizationException;
            $rental = Rental::query()->lockForUpdate()->findOrFail($rental->id);
            if ($rental->status !== 'active' || (int) $rental->histories()->max('id') !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Transaksi sudah berubah atau tidak aktif. Muat ulang detail.']);
            }
            $this->assertSettled($rental);
            $rental->load('items');
            $this->settleLocked($rental, $actor, $data);
            return $rental;
        }, 3);
    }

    /** Caller owns the rental write lock and has checked revision and authorization. */
    public function settleLocked(Rental $rental, User $actor, array $data): void
    {
        if (DB::transactionLevel() === 0) throw new LogicException('Settlement requires a locked transaction.');
        $balance = $rental->paymentState()['balance_due'];
        if ($rental->status !== 'active' || $balance <= 0) {
            throw ValidationException::withMessages(['expected_balance' => 'Tidak ada sisa pembayaran yang perlu dilunasi.']);
        }
        if ((int) ($data['expected_balance'] ?? 0) !== $balance || ! ($data['settlement_confirmed'] ?? false)) {
            throw ValidationException::withMessages(['expected_balance' => 'Konfirmasi pelunasan seluruh sisa pembayaran sebelum melanjutkan.']);
        }
        try {
            $method = $this->requiredMethod($data['settlement_method'] ?? null);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['settlement_method' => 'Pilih metode pelunasan yang aktif.']);
        }
        $tendered = $this->cashTender($method, $balance, $data['settlement_cash_tendered'] ?? null, true, 'settlement_cash_tendered');
        $before = RentalAuditSnapshot::capture($rental);
        $rental->fill(['paid_amount' => $rental->total_amount, 'paid_at' => now()]);
        if ($rental->payment_method_id === null) {
            $rental->fill(['payment_method_id' => $method->id, 'payment_method_snapshot' => $method->only(['ulid', 'code', 'name'])]);
        }
        $rental->save();
        $history = $rental->histories()->create([
            'actor_id' => $actor->id, 'actor_snapshot' => $actor->only(['ulid', 'name', 'username']),
            'action' => 'settled', 'before' => $before,
            'after' => [...RentalAuditSnapshot::capture($rental), 'payment_delta' => $balance, 'payment_adjustment_method' => $method->only(['ulid', 'code', 'name'])],
            'reason' => null,
        ]);
        $this->record($rental, $history, 'settlement', $balance, $method, 'Pelunasan sisa sewa.', $tendered);
        $this->assertSettled($rental);
    }

    public function requiredMethod(?string $code): PaymentMethod
    {
        return $this->method($code) ?? throw ValidationException::withMessages(['payment_method' => 'Pilih metode pembayaran atau refund.']);
    }

    /** Do not infer tender/change for legacy requests. Cash UI must supply actual tender. */
    public function cashTender(?PaymentMethod $method, int $amount, mixed $tendered, bool $required = true, string $field = 'cash_tendered'): ?int
    {
        if ($method?->code !== 'cash' || $amount <= 0) {
            if ($tendered !== null) throw ValidationException::withMessages([$field => 'Uang tunai hanya untuk pembayaran tunai yang positif.']);
            return null;
        }
        if ($tendered === null && ! $required) return null;
        if ($tendered === null || (int) $tendered < $amount || (int) $tendered > 1000000000000) {
            throw ValidationException::withMessages([$field => 'Uang diberikan harus minimal sebesar pembayaran dan tidak melebihi batas nominal.']);
        }
        return (int) $tendered;
    }

    public function record(Rental $rental, RentalHistory $history, string $kind, int $amount, ?PaymentMethod $method, ?string $reason, ?int $cashTendered = null): void
    {
        if ($amount === 0) return;
        $expectedAction = match ($kind) {
            'initial', 'deposit' => 'created',
            'settlement' => 'settled',
            'additional', 'refund' => 'updated',
            'late_fee' => 'returned',
            default => throw new LogicException('Unknown payment event.'),
        };
        $positive = in_array($kind, ['initial', 'deposit', 'settlement', 'additional', 'late_fee'], true);
        if ($history->action !== $expectedAction || ($amount > 0) !== $positive || abs($amount) > 1000000000000) {
            throw new LogicException('Payment event does not match its audit action or amount.');
        }
        if (DB::transactionLevel() === 0 || ! $method || (int) $history->rental_id !== (int) $rental->id) {
            throw new LogicException('Payment event requires a transaction, matching history and payment method.');
        }
        if ($cashTendered !== null && ($method->code !== 'cash' || $cashTendered < $amount || ! in_array($kind, ['initial', 'deposit', 'settlement'], true))) {
            throw new LogicException('Invalid cash tender for ledger entry.');
        }
        $rental->payments()->create([
            'rental_history_id' => $history->id, 'actor_id' => $history->actor_id, 'actor_snapshot' => $history->actor_snapshot,
            'payment_method_id' => $method->id, 'payment_method_snapshot' => $method->only(['ulid', 'code', 'name']),
            'kind' => $kind, 'amount' => $amount, 'cash_tendered' => $cashTendered, 'reason' => $reason,
        ]);
    }
}
